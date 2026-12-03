<?php

declare(strict_types=1);

namespace Neo\Security\Ddos\Store;

use Closure;
use Neo\Foundation\Runtime\Swoole\SwooleApi;
use RuntimeException;

/**
 * Общая память Swoole\Table (или OpenSwoole\Table): видна всем воркерам, не требует блокировок ввода-вывода.
 *
 * Таблицу нужно создать ДО запуска сервера (в master), иначе воркеры получат каждый свою копию:
 * `SwooleTableStore::create($size)` вызывается из `php cli serve:swoole`.
 *
 * Если таблица переполнена, новые записи не сохраняются (set вернёт false): детектор перестаёт
 * замечать новых посетителей, но сайт не падает. Аварийный режим critical таблицей не пользуется.
 */
final class SwooleTableStore implements Store
{
    private const int VALUES = 5;

    private function __construct(private readonly object $table) {}

    public static function create(int $size): self
    {
        if (!SwooleApi::available()) {
            throw new RuntimeException('Swoole\Table недоступна: расширение swoole не загружено.');
        }

        $class = SwooleApi::cls('Table');
        $table = new $class(max(1024, $size));
        $table->column('exp', $class::TYPE_INT, 8);

        for ($i = 0; $i < self::VALUES; $i++) {
            $table->column('v' . $i, $class::TYPE_INT, 8);
        }

        $table->create();

        return new self($table);
    }

    /** Для тестов: любой объект с методами get/set/del. */
    public static function wrap(object $table): self
    {
        return new self($table);
    }

    public function update(string $key, Closure $fn, int $ttl): array
    {
        $value = $fn($this->get($key));

        $row = ['exp' => time() + $ttl];

        for ($i = 0; $i < self::VALUES; $i++) {
            $row['v' . $i] = (int) ($value[$i] ?? 0);
        }

        $this->table->set($this->key($key), $row); # false при переполнении: молча теряем запись

        return $value;
    }

    public function get(string $key): array
    {
        $row = $this->table->get($this->key($key));

        if (!is_array($row)) {
            return [];
        }

        if ((int) $row['exp'] <= time()) {
            $this->table->del($this->key($key));

            return [];
        }

        $value = [];

        for ($i = 0; $i < self::VALUES; $i++) {
            $value[] = (int) $row['v' . $i];
        }

        return $value;
    }

    public function forget(string $key): void
    {
        $this->table->del($this->key($key));
    }

    /** Ключ таблицы не длиннее 63 байт: длинное сворачиваем в хэш. */
    private function key(string $key): string
    {
        return strlen($key) <= 63 ? $key : substr(sha1($key), 0, 40);
    }
}
