<?php

declare(strict_types=1);

namespace Modules\CMS\Admin;

use Modules\Admin\Menu\MenuSection;

/**
 * Отсеки бокового меню админки, которые добавляет CMS. Растёт вместе с ресурсами:
 * каждая итерация дописывает сюда свои пункты (записи, страницы, таксономии, комментарии и т.д.).
 */
final class CmsMenu
{
    /** @return list<MenuSection> */
    public static function sections(): array
    {
        return [];
    }
}
