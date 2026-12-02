# Notifications: уведомления

Одно уведомление, несколько каналов доставки: `mail`, `database`, `file`, `telegram`, `broker`.

Настройки по умолчанию лежат в модуле (`neo/Communication/Notification/config.php`, `neo/Communication/Telegram/config.php`). Чтобы переопределить, создайте `app/Config/Notifications.php` или `app/Config/Telegram.php` (ключ верхнего уровня заменяется целиком).

## 1. Уведомление

```php
namespace App\Notifications;

use Neo\Communication\Notification\Messages\MailMessage;
use Neo\Communication\Notification\Messages\TelegramMessage;
use Neo\Communication\Notification\Notification;
use Neo\Communication\Notification\ShouldQueue;

final class InvoicePaid extends Notification implements ShouldQueue   // ShouldQueue: через очередь
{
    public function __construct(public int $invoiceId, public string $amount) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'telegram'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())->subject('Счёт оплачен')->greeting('Здравствуйте!')
            ->line("Получен платёж {$this->amount}.")
            ->action('Открыть счёт', url('/invoices/' . $this->invoiceId))
            ->line('Спасибо!');
    }

    public function toDatabase(object $notifiable): array
    {
        return ['invoice' => $this->invoiceId, 'amount' => $this->amount];
    }

    public function toTelegram(object $notifiable): TelegramMessage|string
    {
        return "Счёт #{$this->invoiceId} оплачен: {$this->amount}";
    }
}
```

Для канала нужен метод `toXxx`; если его нет, канал пропускается. `toDatabase()`, `toFile()`, `toBroker()` по умолчанию берут `toArray()`.

## 2. Получатели

Подключите трейт к модели:

```php
class User extends Model { use Neo\Communication\Notification\Notifiable; }

$user->notify(new InvoicePaid(5, '1 200 ₽'));
$user->notifyNow(new InvoicePaid(5, '1 200 ₽'));        // мимо очереди
Notification::send($users, new InvoicePaid(5, '1 200 ₽'));
Notification::route('mail', 'ops@example.com')->route('telegram', '-100123')->notify(new InvoicePaid(5, '1 200 ₽'));
```

Адреса по каналам (переопределяются методами модели `routeNotificationForMail()`, `routeNotificationForTelegram()`):

| Канал | По умолчанию |
|---|---|
| `mail` | `$user->email` |
| `telegram` | `$user->telegram_chat_id`, иначе `TELEGRAM_CHAT_ID` |
| `database`, `file`, `broker` | `$user->id` |

## 3. Каналы

| Канал | Что делает | Настройки |
|---|---|---|
| `mail` | письмо через `Mail` (`MailMessage` или любой `Mailable`) | `app/Config/Mail.php` |
| `database` | запись в таблицу `notifications` (история пользователя, `read_at`) | `notifications.database` |
| `file` | JSON-строка в `app/Storage/Logs/notifications.log` | `notifications.file.path` |
| `telegram` | сообщение бота (`TelegramMessage`: `html()`, `button()`, `silent()`, `to()`) | `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID` в `.env` |
| `broker` | публикация в тему брокера `notifications.<id>` для живых подписчиков | `notifications.broker` |

История из БД:

```php
$user->unreadNotifications();       // список, новые сверху
$user->notifications();
$user->markNotificationsAsRead();
```

`php cli notifications:prune --days=90` удаляет старые прочитанные (по умолчанию в расписании приложения).

Свой канал:

```php
Notification::extend('sms', fn () => new SmsChannel());   // реализует Channel::send($notifiable, $notification)
// в via(): return ['sms'];
```

## 4. Очередь

С `ShouldQueue` на каждый канал и получателя создаётся **отдельная задача**: сбой Telegram не повторяет уже ушедшее письмо. Получатель хранится ссылкой (класс + id), модель загружается заново при выполнении; удалённый получатель пропускается. Соединение и очередь: `onConnection()`/`onQueue()`/`delay()` уведомления либо `notifications.queue`. Через брокер: `'queue' => ['connection' => 'broker', 'queue' => 'notifications']`.

Без `ShouldQueue` каналы выполняются по очереди в запросе; сбой одного канала не отменяет остальные, первая ошибка пробрасывается в конце.

## 5. Где что хранится

| Механизм | Назначение | Где |
|---|---|---|
| Broker storage | транспортные сообщения, доставка, подтверждения | файл SQLite брокера |
| Queue database | постоянная очередь задач (драйвер `database`) и `failed_jobs` | БД приложения |
| Notifications database | история уведомлений пользователя | БД приложения, `notifications` |
| Logger storage | история логов и ошибок | файлы `app/Storage/Logs` (+ Telegram как канал оповещения) |
