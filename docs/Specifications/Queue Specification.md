# Queue: очереди задач

Очередь выносит медленную работу (письма, отчёты, вызовы внешних API) из HTTP-запроса в фоновый демон.

```
Job::dispatch() → очередь (БД или брокер) → php cli serve:queue → handle()
```

## 1. Быстрый старт

```bash
php cli migrate                       # создаёт таблицы jobs и failed_jobs
```

`.env`:

```
QUEUE_CONNECTION=database
```

Задача:

```php
namespace App\Jobs;

use Neo\Foundation\Queue\Job;

final class SendInvoice extends Job
{
    public int $tries = 5;
    public array $backoff = [10, 60, 300];   // пауза перед 2-й, 3-й, ... попыткой, секунды

    public function __construct(public int $invoiceId) {}

    public function handle(InvoiceService $service): void   // зависимости подставит контейнер
    {
        $service->send($this->invoiceId);
    }

    public function failed(\Throwable $e): void {}           // после последней неудачной попытки
}
```

Отправка:

```php
SendInvoice::dispatch(42);
SendInvoice::dispatch(42)->onQueue('billing')->delay(60);
SendInvoice::dispatch(42)->onConnection('broker');
SendInvoice::dispatchSync(42);              // выполнить сразу, мимо очереди
Queue::later(300, new SendInvoice(42));     // фасад Queue
```

Демон:

```bash
php cli serve:queue
```

## 2. Соединения и драйверы

Настраиваются в `app/Config/Queue.php`.

| Драйвер | Хранение | Когда |
|---|---|---|
| `sync` | нет, задача выполняется сразу | разработка, тесты |
| `database` | таблица `jobs` в БД приложения | простой надёжный вариант, один сервер или общая БД |
| `broker` | собственный брокер (`serve:broker`) | высокая частота задач, мгновенная доставка без опроса |

Драйвер `database` берёт задачу условным `UPDATE ... WHERE reserved_at IS NULL`: безопасно при нескольких воркерах на SQLite и MySQL без блокировок строк. Если воркер умер посреди задачи, она вернётся в очередь через `retry_after` секунд (значение должно быть больше самого долгого `timeout`).

Свой драйвер: `Queue::extend('redis', fn (array $config, QueueManager $q) => new RedisQueue($config))`, класс реализует `QueueDriver`.

## 3. Демон `serve:queue`

```bash
php cli serve:queue                                 # соединение QUEUE_CONNECTION, очередь default
php cli serve:queue --queue=critical,default,mail  # приоритет слева направо
php cli serve:queue --connection=broker
php cli serve:queue --once                          # одна задача и выход
php cli serve:queue --stop-when-empty               # разобрать накопившееся и выйти
php cli serve:queue --max-time=3600 --memory=128    # самоперезапуск раз в час или при росте памяти
```

| Опция | По умолчанию | Смысл |
|---|---|---|
| `--connection` | `QUEUE_CONNECTION` | соединение |
| `--queue` | очередь соединения | список очередей по приоритету |
| `--sleep` | 3 | пауза при пустой очереди (для брокера срок ожидания на его стороне) |
| `--tries` | 0 | перекрыть число попыток всех задач |
| `--max-jobs`, `--max-time`, `--memory` | 0, 0, 128 | лимиты, по достижении демон корректно выходит |
| `--once`, `--stop-when-empty` | выкл. | разовые режимы |

Остановка по Ctrl+C или SIGTERM: демон доделывает текущую задачу и выходит. Таймаут задачи (`public int $timeout = 60`) требует расширения `pcntl` (Linux/macOS).

**Код загружается один раз.** После деплоя перезапустите демон (`supervisorctl restart neo-queue` или `systemctl restart neo-queue`).

### Жизненный цикл задачи

```
pop → handle() → ack                                        успех
pop → исключение, попытки остались → release(backoff)      повтор позже
pop → исключение, попыток нет → failed_jobs + Job::failed() + Log::report() + ack
```

Задача, которую нельзя восстановить (класс удалён, подпись не совпала), сразу попадает в `failed_jobs`.

### supervisor

`/etc/supervisor/conf.d/neo-queue.conf`:

```ini
[program:neo-queue]
command=/usr/bin/php /var/www/app/cli serve:queue --max-time=3600
directory=/var/www/app
user=www-data
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=70
stdout_logfile=/var/log/neo-queue.log
redirect_stderr=true
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
```

### systemd

```ini
[Unit]
Description=Neo queue worker
After=network.target

[Service]
User=www-data
WorkingDirectory=/var/www/app
ExecStart=/usr/bin/php cli serve:queue --max-time=3600
Restart=always
RestartSec=3
TimeoutStopSec=70

[Install]
WantedBy=multi-user.target
```

## 4. Упавшие задачи

| Команда | Назначение |
|---|---|
| `php cli queue:failed` | список упавших задач и причины |
| `php cli queue:retry 5` / `queue:retry all` | вернуть в очередь (по id или uuid) |
| `php cli queue:forget 5` | удалить одну |
| `php cli queue:flush` | удалить все |
| `php cli queue:clear --queue=default` | очистить ожидающие задачи очереди |

Таблица `failed_jobs` общая для всех драйверов и лежит в БД приложения.

## 5. Безопасность и сериализация

- В очередь кладётся сериализованный объект задачи. Он **подписан HMAC ключом `APP_KEY`**: воркер выполняет только подписанное (защита от подмены данных в БД или брокере). Смена `APP_KEY` делает невыполнимыми уже лежащие в очереди задачи.
- Храните в свойствах задач скаляры, массивы и простые объекты. Вместо модели передавайте её id и загружайте в `handle()`. Замыкания и соединения сериализовать нельзя (будет понятная ошибка).
- Не кладите в задачу секреты: payload лежит в таблице. Берите их из конфигурации в `handle()`.

## 6. События

Через `Dispatcher`: `queue.job.processing`, `queue.job.processed`, `queue.job.failed`.

## 7. Тесты

Для тестов используйте `QUEUE_CONNECTION=sync` (задачи выполняются сразу) либо проверяйте `dispatchSync()`.
