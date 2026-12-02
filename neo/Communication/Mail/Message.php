<?php

declare(strict_types=1);

namespace Neo\Communication\Mail;

/**
 * Готовое к отправке письмо: адреса, тема, тело (html и/или text), вложения.
 *
 *   Mail::raw('Привет', fn (Message $m) => $m->to('a@b.c')->subject('Тема'));
 */
final class Message
{
    public ?Address $from = null;

    /** @var list<Address> */
    public array $to = [];

    /** @var list<Address> */
    public array $cc = [];

    /** @var list<Address> */
    public array $bcc = [];

    /** @var list<Address> */
    public array $replyTo = [];

    public string $subject = '';

    public ?string $html = null;

    public ?string $text = null;

    /** @var list<array{path: ?string, data: ?string, name: string, mime: string}> */
    public array $attachments = [];

    /** @var array<string, string> */
    public array $headers = [];

    public function from(mixed $address, ?string $name = null): self
    {
        $this->from = Address::list($address, $name)[0] ?? null;

        return $this;
    }

    public function to(mixed $address, ?string $name = null): self
    {
        array_push($this->to, ...Address::list($address, $name));

        return $this;
    }

    public function cc(mixed $address, ?string $name = null): self
    {
        array_push($this->cc, ...Address::list($address, $name));

        return $this;
    }

    public function bcc(mixed $address, ?string $name = null): self
    {
        array_push($this->bcc, ...Address::list($address, $name));

        return $this;
    }

    public function replyTo(mixed $address, ?string $name = null): self
    {
        array_push($this->replyTo, ...Address::list($address, $name));

        return $this;
    }

    public function subject(string $subject): self
    {
        $this->subject = trim(str_replace(["\r", "\n"], ' ', $subject));

        return $this;
    }

    public function html(string $html): self
    {
        $this->html = $html;

        return $this;
    }

    public function text(string $text): self
    {
        $this->text = $text;

        return $this;
    }

    public function attach(string $path, ?string $name = null, ?string $mime = null): self
    {
        $this->attachments[] = ['path' => $path, 'data' => null, 'name' => $name ?? basename($path), 'mime' => $mime ?? (mime_content_type($path) ?: 'application/octet-stream')];

        return $this;
    }

    public function attachData(string $data, string $name, string $mime = 'application/octet-stream'): self
    {
        $this->attachments[] = ['path' => null, 'data' => $data, 'name' => $name, 'mime' => $mime];

        return $this;
    }

    public function header(string $name, string $value): self
    {
        $this->headers[preg_replace('/[^A-Za-z0-9-]/', '', $name) ?? ''] = trim(str_replace(["\r", "\n"], ' ', $value));

        return $this;
    }

    /** @return list<Address> все адресаты конверта (to + cc + bcc) */
    public function recipients(): array
    {
        return [...$this->to, ...$this->cc, ...$this->bcc];
    }
}
