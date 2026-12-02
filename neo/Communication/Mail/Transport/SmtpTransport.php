<?php

declare(strict_types=1);

namespace Neo\Communication\Mail\Transport;

use Neo\Communication\Mail\Address;
use Neo\Communication\Mail\Exceptions\MailException;
use Neo\Communication\Mail\Message;

/**
 * SMTP-клиент без внешних библиотек: implicit TLS (порт 465), STARTTLS (587), без шифрования (1025 для Mailpit),
 * авторизация AUTH PLAIN / LOGIN. Одно соединение на письмо.
 *
 * Настройки (app/Config/Mail.php, значения из .env):
 *   host, port, encryption (tls | ssl | null), username, password, timeout, verify_peer, local_domain
 */
final class SmtpTransport implements Transport
{
    /** @var resource|null */
    private $stream = null;

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config) {}

    public function send(Message $message, string $mime): void
    {
        try {
            $this->open();
            $this->handshake();

            $from = $message->from;
            $this->command('MAIL FROM:<' . $from?->email . '>', [250]);

            $accepted = 0;

            foreach ($message->recipients() as $recipient) {
                /** @var Address $recipient */
                try {
                    $this->command('RCPT TO:<' . $recipient->email . '>', [250, 251]);
                    $accepted++;
                } catch (MailException) {
                    // Сервер отклонил одного адресата: остальным письмо всё равно уйдёт.
                }
            }

            if ($accepted === 0) {
                throw new MailException('SMTP-сервер отклонил всех получателей.');
            }

            $this->command('DATA', [354]);

            # Точка в начале строки удваивается (dot-stuffing), конец данных: CRLF.CRLF.
            $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $mime)) ?? $mime;
            $this->write(str_replace("\n", "\r\n", $data) . "\r\n.\r\n");
            $this->expect([250]);

            $this->command('QUIT', [221, 250], tolerant: true);
        } finally {
            $this->close();
        }
    }

    private function open(): void
    {
        $host = (string) ($this->config['host'] ?? '127.0.0.1');
        $port = (int) ($this->config['port'] ?? 587);
        $encryption = strtolower((string) ($this->config['encryption'] ?? ''));
        $timeout = (float) ($this->config['timeout'] ?? 10);

        $context = stream_context_create(['ssl' => [
            'verify_peer' => (bool) ($this->config['verify_peer'] ?? true),
            'verify_peer_name' => (bool) ($this->config['verify_peer'] ?? true),
            'peer_name' => $host,
        ]]);

        $scheme = $encryption === 'ssl' ? 'ssl' : 'tcp';
        $stream = @stream_socket_client("{$scheme}://{$host}:{$port}", $errno, $error, $timeout, STREAM_CLIENT_CONNECT, $context);

        if ($stream === false) {
            throw new MailException("SMTP {$host}:{$port} недоступен: {$error} ({$errno}).");
        }

        stream_set_timeout($stream, (int) $timeout);
        $this->stream = $stream;
        $this->expect([220]);
    }

    private function handshake(): void
    {
        $domain = (string) ($this->config['local_domain'] ?? '') ?: (gethostname() ?: 'localhost');
        $capabilities = $this->command('EHLO ' . $domain, [250]);
        $encryption = strtolower((string) ($this->config['encryption'] ?? ''));

        if ($encryption === 'tls') {
            $this->command('STARTTLS', [220]);

            if (@stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new MailException('Не удалось включить TLS (STARTTLS).');
            }

            $capabilities = $this->command('EHLO ' . $domain, [250]);
        }

        $username = (string) ($this->config['username'] ?? '');

        if ($username === '') {
            return;
        }

        $password = (string) ($this->config['password'] ?? '');

        if (stripos($capabilities, 'AUTH') !== false && stripos($capabilities, 'PLAIN') === false && stripos($capabilities, 'LOGIN') !== false) {
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($username), [334]);
            $this->command(base64_encode($password), [235]);

            return;
        }

        $this->command('AUTH PLAIN ' . base64_encode("\0{$username}\0{$password}"), [235]);
    }

    /**
     * @param list<int> $ok
     *
     * @return string текст ответа
     */
    private function command(string $line, array $ok, bool $tolerant = false): string
    {
        try {
            $this->write($line . "\r\n");

            return $this->expect($ok);
        } catch (MailException $e) {
            if ($tolerant) {
                return '';
            }

            throw $e;
        }
    }

    private function write(string $data): void
    {
        $length = strlen($data);

        for ($written = 0; $written < $length;) {
            $n = @fwrite($this->stream, substr($data, $written));

            if ($n === false || $n === 0) {
                throw new MailException('SMTP: соединение потеряно при отправке.');
            }

            $written += $n;
        }
    }

    /**
     * Читает ответ (в том числе многострочный «250-...») и проверяет код.
     *
     * @param list<int> $ok
     */
    private function expect(array $ok): string
    {
        $text = '';

        while (($line = fgets($this->stream, 4096)) !== false) {
            $text .= $line;

            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }

        if ($text === '') {
            throw new MailException('SMTP: сервер не ответил (таймаут или разрыв).');
        }

        $code = (int) substr($text, 0, 3);

        if (!in_array($code, $ok, true)) {
            throw new MailException('SMTP: неожиданный ответ ' . trim($text));
        }

        return $text;
    }

    private function close(): void
    {
        if (is_resource($this->stream)) {
            @fclose($this->stream);
        }

        $this->stream = null;
    }
}
