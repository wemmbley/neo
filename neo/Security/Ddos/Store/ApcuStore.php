<?php

declare(strict_types=1);

namespace Neo\Security\Ddos\Store;

use Closure;

/**
 * APCu: общая память процессов FPM одного пула. Запись защищена короткой блокировкой (apcu_add как mutex).
 * Если блокировку взять не удалось (редко и ненадолго), операция выполняется без неё: эвристике
 * недосчёт не страшен, а зависший счётчик страшен.
 */
final class ApcuStore implements Store
{
    public function __construct(private readonly string $prefix = 'neo:ddos:') {}

    public static function available(): bool
    {
        return function_exists('apcu_fetch') && function_exists('apcu_enabled') && apcu_enabled();
    }

    public function update(string $key, Closure $fn, int $ttl): array
    {
        $lock = $this->prefix . 'lock:' . $key;
        $locked = false;

        for ($i = 0; $i < 20 && !($locked = apcu_add($lock, 1, 1)); $i++) {
            usleep(100);
        }

        try {
            $value = $fn($this->get($key));
            apcu_store($this->prefix . $key, $value, max(1, $ttl));

            return $value;
        } finally {
            if ($locked) {
                apcu_delete($lock);
            }
        }
    }

    public function get(string $key): array
    {
        $value = apcu_fetch($this->prefix . $key, $found);

        return $found && is_array($value) ? $value : [];
    }

    public function forget(string $key): void
    {
        apcu_delete($this->prefix . $key);
    }
}
