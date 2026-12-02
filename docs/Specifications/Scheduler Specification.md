# Scheduler: планировщик заданий

Планировщик запускает команды, код и задачи очереди по расписанию. Расписание описывается в PHP, а операционной системе нужна **одна** запись cron, которая раз в минуту вызывает `php cli schedule:run`.

```
cron (раз в минуту) → php cli schedule:run → какие задания «созрели»? → запускает их
```

Сам планировщик ничего не запускает по таймеру: без записи в cron (или `schedule:work`) задания выполняться не будут.

## 1. Описание расписания

Файл `app/Console/schedule.php` (путь задаётся в `app/Config/Schedule.php`):

```php
use Neo\Foundation\Schedule\Schedule;

return function (Schedule $schedule): void {
    $schedule->command('notifications:prune --days=90')->dailyAt('03:30')->withoutOverlapping();
    $schedule->command('queue:retry all')->hourly();
    $schedule->job(new App\Jobs\DailyReport())->dailyAt('08:00')->weekdays();
    $schedule->call(fn () => Cache::flush())->weekly();
    $schedule->exec('df -h > /tmp/disk.txt')->daily();
};
```

Что можно планировать:

| Метод | Что запускает | Где выполняется |
|---|---|---|
| `command('имя арг --опция')` | консольную команду приложения | дочерний процесс `php cli ...` |
| `call(callable)` | замыкание или callable, зависимости подставляет контейнер | процесс `schedule:run` |
| `job(Job\|класс)` | задачу очереди (уходит в очередь, см. Queue Specification) | воркер очереди |
| `exec('shell-команда')` | любую команду ОС | дочерний процесс |

### Периодичность

| Метод | Cron |
|---|---|
| `everyMinute()` (по умолчанию) | `* * * * *` |
| `everyTwoMinutes()`, `everyFiveMinutes()`, `everyTenMinutes()`, `everyFifteenMinutes()`, `everyThirtyMinutes()` | каждые 2, 5, 10, 15, 30 минут |
| `hourly()` / `hourlyAt(17)` | в начале часа / в 17 минут каждого часа |
| `everyTwoHours()`, `everySixHours()` | каждые 2 и 6 часов |
| `daily()` / `dailyAt('13:30')` | 00:00 / 13:30 |
| `twiceDaily(1, 13)` | 01:00 и 13:00 |
| `weekly()` / `weeklyOn(1, '8:00')` | воскресенье 00:00 / понедельник 08:00 |
| `monthly()` / `monthlyOn(15, '09:00')` | 1-го числа 00:00 / 15-го в 09:00 |
| `quarterly()`, `yearly()` | раз в квартал, раз в год |
| `cron('0 9 * * mon-fri')` | любое выражение из пяти полей |

Ограничения по дням комбинируются с периодичностью: `->dailyAt('09:00')->weekdays()`. Доступны `weekdays()`, `weekends()`, `mondays()` … `sundays()`, `days(1, 3, 5)`.

### Условия и поведение

```php
->between('8:00', '18:00')          // только в окне времени (можно через полночь: '22:00', '06:00')
->unlessBetween('12:00', '13:00')   // кроме окна
->when(fn () => Feature::on())      // только если true
->skip(fn () => Maintenance::on())  // пропустить, если true
->environments('production')        // только при APP_ENV=production
->timezone('Europe/Kyiv')           // по умолчанию schedule.timezone (APP_TIMEZONE)
->withoutOverlapping(30)            // не запускать, пока не завершился предыдущий (замок снимется сам через 30 минут)
->runInBackground()                 // запускать параллельно с остальными заданиями этого прогона
->appendOutputTo($path)             // вывод команды в файл (по умолчанию отбрасывается)
->name('nightly-cleanup')           // имя для списка и замков
->before(fn () => ...)->after(fn () => ...)
->onSuccess(fn () => ...)->onFailure(fn (Throwable $e) => ...)
```

Неудачное задание (команда с ненулевым кодом или исключение) попадает в репортинг логов: файл и Telegram, если он включён (см. Logger Telegram).

## 2. Настройка CRON

### Linux / macOS

Откройте crontab пользователя, от которого работает приложение (обычно `www-data` или ваш пользователь):

```bash
sudo crontab -u www-data -e
```

Добавьте одну строку:

```cron
* * * * * cd /var/www/app && /usr/bin/php cli schedule:run >> /dev/null 2>&1
```

- `cd /var/www/app` обязателен: пути в конфигах считаются от корня проекта.
- Путь к PHP узнайте командой `which php`. Версия должна быть 8.5 или выше: проверьте `php -v` **тем же пользователем**, под которым работает cron.
- Хотите вести журнал запусков: замените `/dev/null` на файл, например `>> /var/log/neo-schedule.log 2>&1`.
- Проверка: `php cli schedule:list` покажет задания и время ближайшего запуска, `php cli schedule:run` выполнит то, что должно сработать прямо сейчас.

Права: пользователь cron должен иметь запись в `app/Storage/` (логи, блокировки `withoutOverlapping`).

### Docker

Вариант 1: отдельный контейнер для планировщика (рекомендуется), без cron:

```yaml
services:
  scheduler:
    image: your-app
    command: php cli schedule:work
    restart: unless-stopped
```

`schedule:work` сам просыпается в начале каждой минуты. Расписание читается при старте, после правки `schedule.php` контейнер нужно перезапустить.

Вариант 2: cron внутри контейнера приложения: установите `cron`, добавьте строку из раздела выше и запускайте `cron -f` рядом с основным процессом.

### systemd (вместо cron)

`/etc/systemd/system/neo-schedule.service`:

```ini
[Unit]
Description=Neo scheduler

[Service]
Type=oneshot
User=www-data
WorkingDirectory=/var/www/app
ExecStart=/usr/bin/php cli schedule:run
```

`/etc/systemd/system/neo-schedule.timer`:

```ini
[Unit]
Description=Run Neo scheduler every minute

[Timer]
OnCalendar=*-*-* *:*:00
AccuracySec=1s
Persistent=false

[Install]
WantedBy=timers.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now neo-schedule.timer
systemctl list-timers | grep neo
```

### Windows

Планировщик заданий Windows: создайте задачу, триггер «Ежедневно», повтор каждые **1 минуту** бесконечно.

- Программа: `C:\php\php.exe`
- Аргументы: `cli schedule:run`
- Рабочая папка: путь к проекту.

Либо запустите `php cli schedule:work` как фоновую службу (например через NSSM).

### Разработка

Не нужен ни cron, ни systemd: `php cli schedule:work` в отдельном терминале.

## 3. Как это работает внутри

1. cron запускает `schedule:run` раз в минуту.
2. Команда загружает `schedule.php`, отбирает задания, у которых `isDue()`: выражение совпало с текущей минутой в нужном часовом поясе, прошли `between/when/skip/environments`.
3. Для каждого:
   - `withoutOverlapping()` берёт файловый замок в `app/Storage/Framework/schedule/`; занят — задание пропускается;
   - `command`/`exec` запускаются дочерним процессом (падение или утечка памяти не задевают остальные); `runInBackground()` запускает их параллельно, прогон дожидается всех;
   - `call` выполняется в процессе `schedule:run`, `job` ставится в очередь.
4. Замок снимается по завершении; если процесс убит, замок истечёт по TTL (`withoutOverlapping($minutes)`, по умолчанию 24 часа).

Тяжёлую работу выносите в `job()`: `schedule:run` должен укладываться в минуту, иначе следующий cron-запуск наложится на предыдущий.

## 4. Команды

| Команда | Назначение |
|---|---|
| `php cli schedule:run` | выполнить созревшие задания (вызывает cron) |
| `php cli schedule:list` | список заданий и время следующего запуска |
| `php cli schedule:work` | планировщик в цикле, без cron |

## 5. Частые проблемы

- **Ничего не запускается.** Проверьте, что cron-запись активна (`crontab -l`), `php cli schedule:run` работает вручную, пользователь cron видит нужный `php`.
- **Задание запускается в «не то» время.** Проверьте `APP_TIMEZONE` и `schedule.timezone`: `dailyAt('03:00')` понимается в этом поясе, а не в поясе сервера.
- **Задание не стартует, хотя время пришло.** Возможно, предыдущий запуск не снял замок `withoutOverlapping`: удалите файлы `app/Storage/Framework/schedule/*.lock` или дождитесь TTL.
- **Замена кода не подхватывается.** `schedule:run` каждый раз новый процесс и читает свежий код. Это касается только `schedule:work`, его нужно перезапускать.
