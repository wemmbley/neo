<?php

declare(strict_types=1);

namespace Neo\Communication\Mail\Console;

use Neo\Communication\Mail\MailManager;
use Neo\Communication\Mail\Message;
use Neo\Foundation\Console\Commands\Command;
use Throwable;

/** Проверка почтовых настроек: `php cli mail:test you@example.com`. */
class MailTestCommand extends Command
{
    protected string $signature = 'mail:test {to : Адрес получателя} {--mailer= : Почтовый канал из app/Config/Mail.php}';

    protected string $description = 'Отправляет тестовое письмо через настроенный канал (MAIL_MAILER)';

    public function __construct(private readonly MailManager $mail)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $mailer = (string) ($this->option('mailer') ?: '');

        try {
            $this->mail->mailer($mailer !== '' ? $mailer : null)->raw(
                'Если вы читаете это письмо, почта настроена правильно. ' . date('Y-m-d H:i:s'),
                fn (Message $m) => $m->to((string) $this->argument('to'))->subject('Тест почты ' . (string) config('app.name', 'Neo')),
            );
        } catch (Throwable $e) {
            $this->error('Письмо не отправлено: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info('Письмо отправлено.');

        return self::SUCCESS;
    }
}
