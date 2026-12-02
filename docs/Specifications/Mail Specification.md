# Mail: отправка почты

Письма собираются встроенным шаблонизатором View (как Blade в Laravel), отправляются через фасад `Mail`. SMTP-клиент встроенный, внешние библиотеки не нужны.

## 1. Настройка SMTP

`.env`:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=user@example.com
MAIL_PASSWORD=secret
MAIL_FROM_ADDRESS=hello@example.com
MAIL_FROM_NAME=Neo
```

Остальное в `app/Config/Mail.php`.

| `MAIL_MAILER` | Что делает |
|---|---|
| `smtp` | отправляет по SMTP |
| `log` (по умолчанию) | пишет письмо целиком в `app/Storage/Logs/mail.log`, не отправляя. Для разработки |
| `array` | копит в памяти, для тестов |

Шифрование: `tls` = STARTTLS (порт 587), `ssl` = сразу TLS (порт 465), пусто = без шифрования (локальный Mailpit, порт 1025). Авторизация PLAIN или LOGIN выбирается по возможностям сервера. Проверка: `php cli mail:test you@example.com` (опция `--mailer=smtp` выбирает канал).

## 2. Письмо как класс

```php
namespace App\Mail;

use Neo\Communication\Mail\Mailable;

final class WelcomeMail extends Mailable
{
    public function __construct(public string $name, public string $url) {}   // public-свойства попадают в шаблон

    public function build(): void
    {
        $this->subject('Добро пожаловать')
             ->view('emails.welcome')                 // src/UI/Views/emails/welcome.blade.php
             ->attach(base_path('app/Storage/Private/terms.pdf'));
    }
}
```

Шаблон `src/UI/Views/emails/welcome.blade.php`:

```blade
<h1>Здравствуйте, {{ $name }}!</h1>
<a href="{{ $url }}">Начать</a>
```

Методы Mailable: `from()`, `to()`, `cc()`, `bcc()`, `replyTo()`, `subject()`, `view($view, $data)`, `text($view)`, `html($string)`, `with($key, $value)`, `attach($path)`, `attachData($data, $name, $mime)`, `header()`, `mailer('smtp')`, `onQueue()`, `onConnection()`, `delay()`.

Текстовая версия строится из HTML автоматически; свою задайте через `text('emails.welcome_text')`.

## 3. Отправка

```php
use Neo\Communication\Mail\Facades\Mail;

Mail::to('a@example.com')->send(new WelcomeMail('Анна', $url));
Mail::to($user)->cc('boss@example.com')->bcc('archive@example.com')->send(new WelcomeMail(...));
Mail::mailer('log')->send(new WelcomeMail(...));            // другой канал

Mail::raw('Просто текст', fn ($m) => $m->to('a@example.com')->subject('Тема'));
Mail::view('emails.welcome', ['name' => 'Анна', 'url' => $url], fn ($m) => $m->to('a@example.com')->subject('Привет'));
```

Получателем может быть email-строка, `'Имя <a@b.c>'`, массив `['a@b.c' => 'Имя']` или объект со свойством `email` (например модель User).

## 4. Через очередь

```php
Mail::to($user)->queue(new WelcomeMail('Анна', $url));
Mail::to($user)->later(600, new WelcomeMail('Анна', $url));
```

Письмо уйдёт отдельной задачей (`SendMailJob`, 3 попытки с паузами 30 с, 2 мин, 10 мин). Очередь выбирается так: `onConnection()`/`onQueue()` письма, затем `mail.queue` в конфиге, затем `QUEUE_CONNECTION`. Для отправки через брокер поставьте `'queue' => ['connection' => 'broker', 'queue' => 'mail']`.

В queued-письме храните скаляры и массивы, а не модели.

## 5. Готовые шаблоны

Пространство имён `mail::` поставляется с фреймворком:

- `mail::notification` письмо с приветствием, абзацами, кнопкой и подписью (его использует `MailMessage` из уведомлений);
- `mail::message` простая обёртка: `{!! $body !!}` в карточке.

## 6. Тесты и свои транспорты

```php
Mail::fake();
Mail::to('a@example.com')->send(new WelcomeMail('Анна', $url));
expect(Mail::sent())->toHaveCount(1);
```

Свой транспорт: `Mail::extend('ses', fn (array $config) => new SesTransport($config))`, класс реализует `Transport::send(Message $message, string $mime)`, затем в `mailers` укажите `'transport' => 'ses'`.

## 7. Безопасность

- Адреса проходят `FILTER_VALIDATE_EMAIL`; переводы строк в темах, именах и заголовках удаляются: инъекция заголовков невозможна.
- Темы и имена с кириллицей кодируются по RFC 2047, тела письма quoted-printable.
- `verify_peer` для TLS включён по умолчанию; отключайте только для самоподписанных сертификатов в разработке.
- Пароль SMTP не логируется.
