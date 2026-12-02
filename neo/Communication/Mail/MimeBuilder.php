<?php

declare(strict_types=1);

namespace Neo\Communication\Mail;

use Neo\Communication\Mail\Exceptions\MailException;

/**
 * Собирает письмо по RFC 5322 / MIME: заголовки, multipart/alternative (text + html),
 * multipart/mixed (вложения). Темы и имена кодируются RFC 2047, тела — quoted-printable.
 */
final class MimeBuilder
{
    public static function build(Message $m): string
    {
        if ($m->from === null) {
            throw new MailException('У письма не задан отправитель (from).');
        }

        if ($m->recipients() === []) {
            throw new MailException('У письма нет получателей.');
        }

        $html = $m->html;
        $text = $m->text ?? ($html !== null ? self::htmlToText($html) : '');

        $headers = [
            'Date' => date('r'),
            'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . $m->from->domain() . '>',
            'From' => $m->from->format(),
            'To' => implode(', ', array_map(static fn (Address $a): string => $a->format(), $m->to)),
        ];

        if ($m->cc !== []) {
            $headers['Cc'] = implode(', ', array_map(static fn (Address $a): string => $a->format(), $m->cc));
        }

        if ($m->replyTo !== []) {
            $headers['Reply-To'] = implode(', ', array_map(static fn (Address $a): string => $a->format(), $m->replyTo));
        }

        if ($m->to === []) {
            unset($headers['To']);
        }

        $headers['Subject'] = self::encodeHeader($m->subject);
        $headers['MIME-Version'] = '1.0';
        $headers['X-Mailer'] = 'Neo Framework';

        foreach ($m->headers as $name => $value) {
            if ($name !== '' && !isset($headers[$name])) {
                $headers[$name] = self::encodeHeader($value);
            }
        }

        if ($m->attachments === []) {
            [$contentHeaders, $body] = self::bodyPart($text, $html);
        } else {
            $boundary = self::boundary();
            [$innerHeaders, $inner] = self::bodyPart($text, $html);
            $parts = ['Content-Type: ' . $innerHeaders['Content-Type'] . "\r\n" . 'Content-Transfer-Encoding: ' . $innerHeaders['Content-Transfer-Encoding'] . "\r\n\r\n" . $inner];

            foreach ($m->attachments as $file) {
                $data = $file['data'] ?? (is_string($file['path']) ? @file_get_contents($file['path']) : false);

                if (!is_string($data)) {
                    throw new MailException("Не удалось прочитать вложение «{$file['name']}».");
                }

                $name = self::encodeHeader($file['name']);
                $parts[] = 'Content-Type: ' . self::clean($file['mime']) . '; name="' . $name . '"' . "\r\n"
                    . 'Content-Transfer-Encoding: base64' . "\r\n"
                    . 'Content-Disposition: attachment; filename="' . $name . '"' . "\r\n\r\n"
                    . chunk_split(base64_encode($data), 76, "\r\n");
            }

            $contentHeaders = ['Content-Type' => 'multipart/mixed; boundary="' . $boundary . '"'];
            $body = '--' . $boundary . "\r\n" . implode('--' . $boundary . "\r\n", array_map(static fn (string $p): string => rtrim($p, "\r\n") . "\r\n", $parts))
                . '--' . $boundary . "--\r\n";
        }

        $lines = [];

        foreach ($headers + $contentHeaders as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        return implode("\r\n", $lines) . "\r\n\r\n" . $body;
    }

    /**
     * Тело без вложений: одна часть или multipart/alternative.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private static function bodyPart(string $text, ?string $html): array
    {
        if ($html === null) {
            return [['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'quoted-printable'], self::qp($text)];
        }

        $boundary = self::boundary();
        $body = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . self::qp($text) . "\r\n"
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . self::qp($html) . "\r\n"
            . '--' . $boundary . "--\r\n";

        return [['Content-Type' => 'multipart/alternative; boundary="' . $boundary . '"', 'Content-Transfer-Encoding' => '8bit'], $body];
    }

    /** Текстовая версия из HTML для клиентов без HTML. */
    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(head|style|script)\b.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<br\s*/?>|</(p|div|tr|h[1-6]|li)>#i', "\n", $html) ?? $html;
        $html = preg_replace_callback('#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', static fn (array $m): string => trim(strip_tags($m[2])) . ' (' . $m[1] . ')', $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/ ?\n ?/", "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    private static function qp(string $text): string
    {
        return quoted_printable_encode(preg_replace('/\r\n|\r|\n/', "\r\n", $text) ?? $text);
    }

    /** RFC 2047: не-ASCII значения заголовков кодируются, управляющие символы удаляются. */
    private static function encodeHeader(string $value): string
    {
        $value = self::clean($value);

        if (preg_match('/^[\x20-\x7E]*$/', $value) === 1) {
            return $value;
        }

        return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n ");
    }

    private static function clean(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }

    private static function boundary(): string
    {
        return '=_Neo_' . bin2hex(random_bytes(12));
    }
}
