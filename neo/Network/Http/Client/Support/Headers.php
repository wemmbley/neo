<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Support;

use InvalidArgumentException;

/**
 * Заголовки HTTP: имена нечувствительны к регистру, значений у имени может быть несколько
 * (`Set-Cookie`). Исходное написание имени сохраняется.
 *
 * Объект неизменяемый: with*() возвращают копию.
 */
final class Headers
{
    /** @var array<string, array{0: string, 1: list<string>}> lower-name => [исходное имя, значения] */
    private array $items = [];

    /**
     * @param array<string, string|int|list<string|int>> $headers
     */
    public function __construct(array $headers = [], bool $validate = true)
    {
        foreach ($headers as $name => $values) {
            foreach ((array) $values as $value) {
                $this->push((string) $name, (string) $value, $validate);
            }
        }
    }

    /** Заголовки, пришедшие с сервера: не проверяются, чтобы кривой, но реальный ответ не терялся. */
    public static function fromWire(array $headers): self
    {
        return new self($headers, false);
    }

    public function has(string $name): bool
    {
        return isset($this->items[strtolower($name)]);
    }

    /** Все значения заголовка. */
    public function all(string $name): array
    {
        return $this->items[strtolower($name)][1] ?? [];
    }

    /** Значения заголовка одной строкой через запятую (для Set-Cookie используйте all()). */
    public function get(string $name, ?string $default = null): ?string
    {
        $values = $this->all($name);

        return $values === [] ? $default : implode(', ', $values);
    }

    /** @return array<string, list<string>> */
    public function toArray(): array
    {
        $out = [];

        foreach ($this->items as [$name, $values]) {
            $out[$name] = $values;
        }

        return $out;
    }

    /** @return list<string> Строки «Имя: значение» для cURL. */
    public function lines(): array
    {
        $lines = [];

        foreach ($this->items as [$name, $values]) {
            foreach ($values as $value) {
                $lines[] = $name . ': ' . $value;
            }
        }

        return $lines;
    }

    /** Заменяет все значения заголовка. */
    public function with(string $name, string|int|array $value): self
    {
        $copy = $this->without($name);

        foreach ((array) $value as $item) {
            $copy->push($name, (string) $item, true);
        }

        return $copy;
    }

    /** Добавляет значение, не трогая существующие. */
    public function withAdded(string $name, string|int $value): self
    {
        $copy = clone $this;
        $copy->push($name, (string) $value, true);

        return $copy;
    }

    public function without(string ...$names): self
    {
        $copy = clone $this;

        foreach ($names as $name) {
            unset($copy->items[strtolower($name)]);
        }

        return $copy;
    }

    private function push(string $name, string $value, bool $validate): void
    {
        if ($validate) {
            # Токен по RFC 9110. CR/LF/NUL в имени или значении означают инъекцию заголовков.
            if ($name === '' || preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/", $name) !== 1) {
                throw new InvalidArgumentException("Недопустимое имя HTTP-заголовка: «{$name}».");
            }

            if (preg_match('/[\r\n\0]/', $value) === 1) {
                throw new InvalidArgumentException("Заголовок «{$name}» содержит перевод строки или NUL.");
            }
        }

        $key = strtolower($name);

        $this->items[$key] ??= [$name, []];
        $this->items[$key][1][] = trim($value, " \t");
    }
}
