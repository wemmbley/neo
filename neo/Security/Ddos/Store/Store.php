<?php

declare(strict_types=1);

namespace Neo\Security\Ddos\Store;

use Closure;

/**
 * Крошечное хранилище счётчиков: ключ => список целых чисел с временем жизни.
 *
 * Только числа и только то, что нужно детектору: так одинаково легко ложится на массив, файл,
 * APCu и общую память Swoole\Table. Сбой хранилища не должен ронять сайт: гейт ловит исключения
 * и пропускает запрос (fail-open).
 */
interface Store
{
    /**
     * Читает запись, применяет функцию и записывает результат, продлевая жизнь записи на $ttl секунд.
     * Насколько операция атомарна, зависит от хранилища (см. README: Swoole\Table и APCu без блокировок
     * между процессами могут чуть недосчитать, для эвристики этого достаточно).
     *
     * @param Closure(list<int>): list<int> $fn получает [] для новой/истёкшей записи
     * @return list<int> записанное значение
     */
    public function update(string $key, Closure $fn, int $ttl): array;

    /** @return list<int> [] если записи нет или она истекла */
    public function get(string $key): array;

    public function forget(string $key): void;
}
