# Broker: собственный брокер сообщений

`php cli serve:broker` запускает TCP-сервер, который принимает, хранит и раздаёт сообщения. Один процесс, цикл событий `StreamLoop`, без внешних зависимостей (Redis и RabbitMQ не нужны).

## 1. Запуск

```bash
php cli serve:broker                                   # 127.0.0.1:9601, хранилище sqlite
php cli serve:broker --workers=2                       # + два встроенных воркера очереди
php cli serve:broker --storage=memory                  # без записи на диск
php cli serve:broker --host=0.0.0.0 --token=СЕКРЕТ     # наружу только с токеном
php cli broker:stats                                   # очереди, подписки, счётчики
```

`.env`:

```
BROKER_HOST=127.0.0.1
BROKER_PORT=9601
BROKER_TOKEN=
BROKER_STORAGE=sqlite
BROKER_WORKERS=0
BROKER_WORKER_QUEUES=default,mail,notifications,logs
```

Если хост не localhost, токен обязателен: без него брокер не стартует. Остальное в `app/Config/Broker.php`.

## 2. Два режима работы с очередями

**Брокер + отдельный демон очереди** (по умолчанию): `serve:broker` принимает сообщения, а `serve:queue --connection=broker` их выполняет. Воркеров можно запускать сколько угодно и на других машинах.

**Брокер принимает и выполняет** (`BROKER_WORKERS=2`): брокер сам запускает N процессов `serve:queue --connection=broker`, перезапускает упавшие и останавливает при выходе. Отдельный демон очереди не нужен: одна команда поднимает всё.

```
QUEUE_CONNECTION=broker
BROKER_WORKERS=2
php cli serve:broker
```

Воркеры выполняются отдельными процессами, поэтому тяжёлая задача не блокирует приём сообщений. `serve:queue` и `serve:broker` остаются независимыми командами.

## 3. Что умеет брокер

- **Очереди** (point-to-point): `push` → `pop` → `ack`/`nack`. Сообщение получает один потребитель.
- **Доставка «минимум один раз»**: выданное, но не подтверждённое сообщение возвращается в очередь, если потребитель отключился или молчит дольше `visibility_timeout` (300 с). Задача должна быть готова выполниться повторно.
- **Ожидание на стороне брокера** (long-poll): пустой `pop` ждёт сообщение до `max_wait` секунд и просыпается от `push`: задержка доставки близка к нулю, воркеры не опрашивают очередь.
- **Отложенные сообщения** (`delay`).
- **Темы** (publish/subscribe): рассылка всем подписчикам без хранения. Подписчик, которого нет онлайн, сообщение не получит.
- Токен, лимит кадра (`max_frame`, 8 МБ), отключение медленных потребителей.
- При перезапуске брокера всё, что числилось выданным, снова доступно (старых потребителей нет). Сообщения в sqlite хранилище сохраняются.

## 4. Использование из кода

```php
use Neo\Network\Broker\Facades\Broker;

Broker::push('reports', $payload);                  // положить в очередь брокера
Broker::publish('chat.7', json_encode($event));     // разослать подписчикам темы
Broker::stats();

$client = Broker::client();                         // свой клиент
$msg = $client->pop(['reports'], wait: 5);          // ['id', 'queue', 'payload', 'attempts'] или null
if ($msg) { /* работа */ $client->ack($msg['id']); }
$client->close();

Broker::client()->subscribe(['chat.7'], function (array $event) {
    echo $event['payload'];                         // вернуть false, чтобы закончить подписку
});
```

Для задач используйте не брокер напрямую, а `Job::dispatch()` при `QUEUE_CONNECTION=broker`.

Клиент блокирующий. Не делите один клиент между корутинами Swoole: для каждой операции берите новый (`Broker::push()` и остальные фасадные методы так и делают).

## 5. Через брокер можно пустить всё остальное

Брокер как единая шина: достаточно указать `connection` = `broker` и очередь.

| Что | Как |
|---|---|
| Задачи | `QUEUE_CONNECTION=broker` |
| Письма | `Mail::to()->queue()` берёт соединение из `mail.queue.connection` (null = QUEUE_CONNECTION) |
| Уведомления с `ShouldQueue` | `notifications.queue.connection` |
| Отчёты об ошибках в Telegram | `LOG_TELEGRAM_VIA=queue`, соединение в `logger.channels.telegram.connection` |
| Живые уведомления подписчикам | канал `broker` в `via()` уведомления |

Например, всё на брокер, а БД под очередь не нужна: `QUEUE_CONNECTION=broker`, `BROKER_WORKERS=2`.

## 6. Устройство хранилища

Транспортные сообщения живут в **собственном файле SQLite брокера** (`app/Storage/Broker/broker.sqlite`, режим WAL), а не в БД приложения. Они быстрые, короткоживущие и многочисленные; им не место рядом с бизнес-данными. `BROKER_STORAGE=memory`: только в памяти, быстрее, но при перезапуске всё теряется.

## 7. Протокол

Один JSON-объект на строку (`\n` в конце), поэтому проверять можно руками: `nc 127.0.0.1 9601`.

```
→ {"id":1,"cmd":"push","queue":"default","payload":"...","delay":0}
← {"id":1,"ok":true,"result":{"id":"6f1c..."}}
→ {"id":2,"cmd":"pop","queues":["default"],"wait":5}
← {"id":2,"ok":true,"result":{"message":{"id":"6f1c...","queue":"default","payload":"...","attempts":1}}}
→ {"id":3,"cmd":"ack","message":"6f1c..."}
← {"id":3,"ok":true,"result":{"acked":true}}
→ {"id":4,"cmd":"subscribe","topics":["chat.7"]}
← {"event":"message","topic":"chat.7","payload":"...","time":1790000000}
```

Команды: `auth` (`token`), `ping`, `push`, `pop`, `ack`, `nack` (`message`, `delay`), `purge` (`queue`), `publish`, `subscribe`, `unsubscribe`, `stats`. Поле `id` всегда номер запроса, идентификатор сообщения передаётся в `message`. Ошибка: `{"id":N,"ok":false,"error":"..."}`.

## 8. Эксплуатация

supervisor:

```ini
[program:neo-broker]
command=/usr/bin/php /var/www/app/cli serve:broker --workers=2
directory=/var/www/app
user=www-data
autostart=true
autorestart=true
stopwaitsecs=15
```

Остановка (SIGTERM): брокер закрывает клиентов, останавливает воркеров (дают 10 секунд доработать задачу) и закрывает хранилище. После деплоя перезапустите брокер, иначе встроенные воркеры будут работать на старом коде.

Ограничения: один процесс брокера на хранилище, без кластеризации; доставка «минимум один раз»; порядок гарантируется внутри очереди только при одном потребителе.
