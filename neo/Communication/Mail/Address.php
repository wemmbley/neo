<?php

declare(strict_types=1);

namespace Neo\Communication\Mail;

use InvalidArgumentException;

/**
 * Адрес получателя: email и необязательное имя. Проверяет формат и защищает от инъекции заголовков.
 */
final class Address
{
    public readonly string $email;

    public readonly ?string $name;

    public function __construct(string $email, ?string $name = null)
    {
        $email = trim($email);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException("Некорректный email: «{$email}».");
        }

        $this->email = $email;
        $name = $name === null ? null : trim(str_replace(["\r", "\n"], ' ', $name));
        $this->name = ($name === '' ? null : $name);
    }

    /**
     * Приводит что угодно к списку адресов:
     *   'a@b.c'                      'Имя <a@b.c>'
     *   ['a@b.c', 'x@y.z']           ['a@b.c' => 'Имя']
     *   объект со свойством email (и необязательно name), например модель User
     *
     * @return list<Address>
     */
    public static function list(mixed $input, ?string $name = null): array
    {
        if ($input instanceof self) {
            return [$input];
        }

        if (is_string($input)) {
            if (preg_match('/^\s*(.*?)\s*<([^<>]+)>\s*$/', $input, $m) === 1) {
                return [new self($m[2], trim($m[1], " \t\"") ?: $name)];
            }

            return [new self($input, $name)];
        }

        if (is_array($input)) {
            $result = [];

            foreach ($input as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $result[] = new self($key, $value);   // ['email' => 'Имя']
                } else {
                    array_push($result, ...self::list($value));
                }
            }

            return $result;
        }

        if (is_object($input) && isset($input->email)) {
            return [new self((string) $input->email, isset($input->name) ? (string) $input->name : $name)];
        }

        throw new InvalidArgumentException('Получатель должен быть email-строкой, массивом или объектом со свойством email.');
    }

    /** Заголовочная форма: `"Имя" <a@b.c>` (имя кодируется RFC 2047, если не ASCII). */
    public function format(): string
    {
        if ($this->name === null) {
            return $this->email;
        }

        if (preg_match('/^[\x20-\x7E]+$/', $this->name) === 1) {
            return '"' . addcslashes($this->name, '"\\') . '" <' . $this->email . '>';
        }

        return '=?UTF-8?B?' . base64_encode($this->name) . '?= <' . $this->email . '>';
    }

    public function domain(): string
    {
        return substr(strrchr($this->email, '@') ?: '@localhost', 1);
    }
}
