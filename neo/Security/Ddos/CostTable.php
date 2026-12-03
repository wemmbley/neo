<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/**
 * Условная стоимость запроса: считаем не штуки, а потребление ресурсов.
 *
 *   статика                    1
 *   обычная страница           2
 *   поиск по каталогу          5
 *   тяжёлая выборка            10
 *   сложный отчёт / экспорт    20
 *
 * Порядок: правила из DDOS_COSTS (первое совпавшее), затем эвристики по пути, затем 2.
 * Запись (POST/PUT/PATCH/DELETE) стоит минимум 3: логин и формы обычно дороже чтения.
 * Эвристики грубые: если ваш путь /search на самом деле дешёвый, задайте `search*=1` в DDOS_COSTS.
 */
final class CostTable
{
    public const array STATIC_EXTENSIONS = [
        'css', 'js', 'mjs', 'map', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp',
        'woff', 'woff2', 'ttf', 'otf', 'eot', 'txt', 'webmanifest', 'mp4', 'webm', 'mp3', 'ogg', 'pdf', 'zip',
    ];

    /** Сегменты пути, по которым распознаём дорогие операции (подстрока сегмента, регистр не важен). */
    private const array REPORT_WORDS = ['report', 'export', 'download-all', 'analytics', 'statistic'];
    private const array QUERY_WORDS = ['search', 'find', 'filter', 'catalog', 'catalogue', 'suggest', 'autocomplete'];

    /** @return array{0: int, 1: bool} стоимость и признак «тяжёлого» эндпоинта */
    public static function classify(string $method, string $path, Settings $settings): array
    {
        $cost = self::base($path, $settings);

        if (!in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $cost = max($cost, 3);
        }

        return [$cost, $cost >= $settings->heavyCost];
    }

    private static function base(string $path, Settings $settings): int
    {
        $path = ltrim($path, '/');

        foreach ($settings->costRules as $pattern => $cost) {
            if (self::glob($pattern, $path)) {
                return $cost;
            }
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension !== '' && in_array($extension, self::STATIC_EXTENSIONS, true)) {
            return 1;
        }

        $lower = strtolower($path);

        foreach (self::REPORT_WORDS as $word) {
            if (str_contains($lower, $word)) {
                return 20;
            }
        }

        foreach (self::QUERY_WORDS as $word) {
            if (str_contains($lower, $word)) {
                return 5;
            }
        }

        return 2;
    }

    /** Шаблон с `*` (любые символы, включая `/`) и `?` (один символ). Регистр не важен. */
    public static function glob(string $pattern, string $path): bool
    {
        $regex = '#^' . strtr(preg_quote(ltrim($pattern, '/'), '#'), ['\*' => '.*', '\?' => '.']) . '$#i';

        return preg_match($regex, ltrim($path, '/')) === 1;
    }
}
