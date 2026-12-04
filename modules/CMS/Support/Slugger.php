<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

/**
 * Превращает заголовок в адрес: кириллица (ru, uk) транслитерируется, всё прочее становится дефисами.
 * Те же правила повторены в public/Resources/JS/cms-admin.min.js: адрес «на лету» при наборе заголовка
 * и адрес, который посчитает сервер, должны совпадать.
 */
final class Slugger
{
    private const MAP = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'zh', 'з' => 'z',
        'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
        'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh',
        'щ' => 'shch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        'і' => 'i', 'ї' => 'yi', 'є' => 'ye', 'ґ' => 'g',
    ];

    /** Максимальная длина адреса: длиннее Google всё равно режет, а путь в БД ограничен. */
    public const MAX = 100;

    public static function slug(string $text, int $max = self::MAX): string
    {
        $text = strtr(mb_strtolower(trim($text)), self::MAP);
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim($text, '-');

        if (strlen($text) > $max) {
            $text = rtrim(substr($text, 0, $max), '-');
        }

        return $text;
    }

    /** Корректен ли уже готовый адрес: латиница, цифры, одиночные дефисы. */
    public static function isValid(string $slug): bool
    {
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
    }
}
