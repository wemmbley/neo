<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/**
 * Обнаружение: решает, ведёт ли себя посетитель как источник нагрузки.
 *
 * Детектор ничего не блокирует и не знает про капчу, редиректы и cookie: он только отвечает
 * «подозрителен или нет». Алгоритм можно заменить, не трогая инфраструктуру ограничений (Gate).
 */
interface Detector
{
    /** Учитывает запрос (его стоимость) и возвращает вывод. */
    public function inspect(string $ip, int $cost, bool $heavy, int $now, Settings $settings): Verdict;

    /** Дописывает стоимость, которая стала известна после ответа (например, реальное время обработки). */
    public function settle(string $ip, int $extraCost, int $now, Settings $settings): Verdict;
}
