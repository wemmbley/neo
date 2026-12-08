<?php

declare(strict_types=1);

namespace Modules\CMS;

use Modules\Admin\AdminMenu;
use Modules\Admin\Explorer\Explorer;
use Modules\Admin\Registry;
use Modules\CMS\Admin\CmsMenu;
use Modules\CMS\Database\Seeders\CmsRolesSeeder;
use Modules\CMS\Explorer\MediaProvider;
use Modules\CMS\Models\Comment;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\Setting;
use Modules\CMS\Models\Term;
use Modules\CMS\Policies\CommentPolicy;
use Modules\CMS\Policies\MenuPolicy;
use Modules\CMS\Policies\PagePolicy;
use Modules\CMS\Policies\PostPolicy;
use Modules\CMS\Policies\SettingsPolicy;
use Modules\CMS\Policies\TermPolicy;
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
        require_once __DIR__ . '/helpers.php';   // cms_setting()
        $this->publish([__DIR__ . '/config.php' => base_path('app/Config/CMS.php')], 'cms');

        if (!$this->enabled()) {
            return;
        }

        $this->loadTranslations(__DIR__ . '/Lang', 'cms');
        # Шаблоны: view('cms::Post'). Именно в register(), как у Admin и Payment: loadViews() только кладёт ресурс в ядро
        # и пространство имён для view не создаёт.
        if (config('view.namespaces.cms') === null) {
            config(['view.namespaces.cms' => __DIR__ . '/Views']);
        }

        # Настройки страниц можно переопределить в app/Config/CMS/Page.php (загрузчик конфигов вложенные папки не читает).
        $pageConfig = base_path('app/Config/CMS/Page.php');

        if (is_file($pageConfig) && is_array($override = require $pageConfig)) {
            config(['cms.page' => array_replace((array) config('cms.page', []), $override)]);
        }

        # Тема: theme::Layout.Header, theme::Pages.About. Папка активной темы.
        # Активная тема выбирается в «Внешний вид → Тема». Читается при запуске процесса: в долгоживущем сервере (Swoole)
        # смена темы вступает в силу после его перезапуска.
        config(['cms.theme.active' => \Modules\CMS\Services\Themes::selected()]);

        if (config('view.namespaces.theme') === null) {
            config(['view.namespaces.theme' => rtrim((string) config('cms.theme.path'), '/\\') . DIRECTORY_SEPARATOR . (string) config('cms.theme.active', 'Minimalism')]);
        }

        # Корень тем: themes::Adminbar.Gutenberg.Bar — общие файлы админбара поверх встроенных (Services\Adminbar).
        if (config('view.namespaces.themes') === null) {
            config(['view.namespaces.themes' => rtrim((string) config('cms.theme.path'), '/\\')]);
        }

        $this->loadMigrations(__DIR__ . '/Database/Migrations');
        $this->loadRoutes(__DIR__ . '/routes.php');

        # Роли и права CMS создаются вместе с ролями ядра (php cli db:seed).
        $seeders = (array) config('database.module_seeders', []);
        $seeders[] = CmsRolesSeeder::class;

        config(['database.module_seeders' => array_values(array_unique($seeders))]);
    }

    public function boot(): void
    {
        if (!$this->enabled()) {
            return;
        }

        # Политики моделей модуля (по соглашению имён они не находятся: модель не в App\Database\Models).
        gate()->policy(Post::class, PostPolicy::class);
        gate()->policy(Term::class, TermPolicy::class);
        gate()->policy(Page::class, PagePolicy::class);
        gate()->policy(Comment::class, CommentPolicy::class);
        gate()->policy(Setting::class, SettingsPolicy::class);
        gate()->policy(Menu::class, MenuPolicy::class);

        if (!$this->adminAvailable()) {
            return;
        }

        # Ресурсы CMS лежат в модуле, админка находит их через дополнительный источник реестра.
        $registry = $this->make(Registry::class);
        $registry->addSource(__DIR__ . '/Admin/Resources', 'Modules\\CMS\\Admin\\Resources');

        # Ресурсы пользователя (app/Admin/CMS/Resources) подключаются после встроенных и заменяют их при совпадении slug.
        $custom = (string) config('cms.resources.path', '');

        if ($custom !== '' && is_dir($custom)) {
            $registry->addSource($custom, (string) config('cms.resources.namespace', 'App\\Admin\\CMS\\Resources'));
        }

        # Проводник медиабиблиотеки: /admin/explorer/media (универсальный проводник админки + провайдер CMS).
        Explorer::register('media', MediaProvider::class);

        # Отсеки меню CMS добавляются после отсеков приложения.
        AdminMenu::extend(static fn (): array => CmsMenu::sections());

        # Выпадающий список «Добавить» в верхней панели: запись и страница.
        $toolbar = (array) config('admin.toolbar', []);
        $toolbar['links'] = [...(array) ($toolbar['links'] ?? []), ['label' => 'admin::ui.toolbar.comments', 'url' => '/' . trim((string) config('admin.url', 'admin'), '/') . '/comments', 'icon' => 'fa-regular fa-comment']];
        $toolbar['add'] = [...(array) ($toolbar['add'] ?? []), CmsMenu::addPost(), CmsMenu::addPage()];

        config(['admin.toolbar' => $toolbar]);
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
