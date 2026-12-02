<?php

declare(strict_types=1);

namespace Neo\Communication\Mail\Facades;

use Neo\Communication\Mail\MailManager;
use Neo\Foundation\Kernel\Facade;
use Neo\Foundation\Kernel\FacadeOf;

/**
 * @method static \Neo\Communication\Mail\Mailer mailer(?string $name = null)
 * @method static \Neo\Communication\Mail\PendingMail to(mixed $address)
 * @method static \Neo\Communication\Mail\PendingMail cc(mixed $address)
 * @method static \Neo\Communication\Mail\PendingMail bcc(mixed $address)
 * @method static void send(\Neo\Communication\Mail\Mailable $mailable)
 * @method static string|int queue(\Neo\Communication\Mail\Mailable $mailable)
 * @method static void raw(string $text, \Closure $callback)
 * @method static void html(string $html, \Closure $callback)
 * @method static void view(string $view, array $data, \Closure $callback)
 * @method static \Neo\Communication\Mail\Transport\ArrayTransport fake()
 * @method static list<\Neo\Communication\Mail\Message> sent()
 */
#[FacadeOf(MailManager::class)]
class Mail extends Facade {}
