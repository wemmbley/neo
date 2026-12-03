<?php

declare(strict_types=1);

namespace Modules\CMS;

use Modules\Admin\AdminMenu;
use Modules\Admin\Registry;
use Modules\CMS\Admin\CmsMenu;
use Modules\CMS\Database\Seeders\CmsRolesSeeder;
use Neo\Foundation\Kernel\ServiceProvider;

/**
 * CMS: страницы, записи, таксономии, комментарии, меню, SEO и темы поверх админки Neo.
 *
 * Подключается общим пулом провайдеров (`app.providers`, после AdminServiceProvider) и работает, только если
 * `cms.enabled` = true. Три слоя независимы:
 *
 *   ядро (пользователи + RBAC)  ничего не знает ни про админку, ни про CMS;
 *   админка                     не знает про CMS, модуль сам регистрирует в ней ресурсы, меню и пункты тулбара;
 *   CMS                         без админки не падает: права и данные остаются, интерфейса просто нет.
 *
 * Права и роли CMS создаёт сидер модуля (Database/Seeders/CmsRolesSeeder), его вызывает сидер ядра через `database.module_seeders`.
 */
class CMSServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(__DIR__ . '/config.php', 'cms');
        $this->publish([__DIR__ . '/config.php' => base_path('app/Config/CMS.php')], 'cms');

        if (!$this->enabled()) {
            return;
        }

        $this->loadTranslations(__DIR__ . '/Lang', 'cms');
        $this->loadViews(__DIR__ . '/Views', 'cms');
        $this->loadMigrations(__DIR__ . '/Database/Migrations');

        # Роли и права CMS создаются вместе с ролями ядра (php cli db:seed).
        $seeders = (array) config('database.module_seeders', []);
        $seeders[] = CmsRolesSeeder::class;

        config(['database.module_seeders' => array_values(array_unique($seeders))]);
    }

    public function boot(): void
    {
        if (!$this->enabled() || !$this->adminAvailable()) {
            return;
        }

        # Ресурсы CMS лежат в модуле, админка находит их через дополнительный источник реестра.
        $this->make(Registry::class)->addSource(__DIR__ . '/Admin/Resources', 'Modules\\CMS\\Admin\\Resources');

        # Отсеки меню CMS добавляются после отсеков приложения.
        AdminMenu::extend(static fn (): array => CmsMenu::sections());
    }

    private function enabled(): bool
    {
        return (bool) config('cms.enabled', true);
    }

    /** Админка подключена (её провайдер загрузил свой конфиг). Без неё CMS остаётся без интерфейса, но не падает. */
    private function adminAvailable(): bool
    {
        return config('admin.url') !== null && class_exists(Registry::class);
    }
}
