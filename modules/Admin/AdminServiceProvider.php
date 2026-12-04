<?php

declare(strict_types=1);

namespace Modules\Admin;

use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Network\Cookie\Middleware\AddQueuedCookiesToResponse;
use Neo\Network\Cookie\Middleware\EncryptCookies;
use Neo\Network\Http\Foundation\Middleware\VerifyCsrfToken;
use Neo\Network\Http\Request;
use Neo\Network\Http\Routing\Middleware\SubstituteBindings;
use Neo\Network\Http\Routing\MiddlewareRegistry;
use Neo\Network\Session\Middleware\StartSession;
use Modules\Admin\Console\AdminFlushCommand;
use Modules\Admin\Console\AdminPublishCommand;
use Modules\Admin\Http\AdminController;
use Modules\Admin\Http\AuthController;
use Modules\Admin\Plugins\PluginManager;
use Modules\Admin\Query\DataTableQuery;
use Neo\Security\RateLimiter\Limit;
use Neo\Security\RateLimiter\RateLimiter;

/**
 * Админ-панель. Добавить в `app.providers` после ORM, ResourceAPI и View.
 *
 * Ресурсы приложения: app/Admin/*Resource.php (см. config.php). Адрес: /admin.
 * Запросы идут через группу middleware «admin» (сессия, CSRF, свой лимитер).
 */
class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        require_once __DIR__ . '/Menu/helpers.php';

        $this->loadConfig(__DIR__ . '/config.php', 'admin');
        $this->publish([__DIR__ . '/config.php' => base_path('app/Config/Admin.php')], 'admin');

        $this->singleton(Registry::class, fn () => new Registry());
        $this->singleton(DataTableQuery::class, fn () => new DataTableQuery());
        $this->singleton(AdminController::class, fn () => new AdminController(
            $this->make(Registry::class),
            $this->make(DataTableQuery::class),
        ));
        $this->singleton(AuthController::class, fn () => new AuthController($this->make(Registry::class)));

        # Роутер читает файлы маршрутов в boot() HttpServiceProvider, поэтому подключаем их здесь.
        $this->loadRoutes(__DIR__ . '/routes.php');

        $this->commands([AdminFlushCommand::class, AdminPublishCommand::class]);

        # Таблица личных раскладок плагинов (admin_user_layouts). Плагины раздела «Мониторинг»: config admin.plugins.
        $this->loadMigrations(__DIR__ . '/Migrations');

        # Переводы интерфейса: __('admin::ui.table.showing'). Папки Ru, En, Ua.
        $this->loadTranslations(__DIR__ . '/Lang', 'admin');
        $this->loadTranslations(__DIR__ . '/Plugins/Lang', 'monitor');
    }

    public function boot(): void
    {
        if (config('view.namespaces.admin') === null) {
            config(['view.namespaces.admin' => __DIR__ . '/Views']);
        }

        # UI-директория приложения (свои поля, виджеты, части каркаса) видна шаблонам как «admin-ui::».
        if (UI::path() !== null && config('view.namespaces.' . UI::NAMESPACE) === null) {
            config(['view.namespaces.' . UI::NAMESPACE => UI::path()]);
        }

        # Свой комплект переводов (php cli admin:publish lang) заменяет встроенный целиком.
        $lang = config('admin.lang');

        if (is_string($lang) && $lang !== '' && is_dir($lang)) {
            $this->loadTranslations($lang, 'admin');
        }

        $this->registerMiddlewareGroup();

        PluginManager::boot();

        $limiter = $this->make(RateLimiter::class);

        if ($limiter->limiter('admin') === null) {
            $limiter->for('admin', static fn (Request $request): Limit => Limit::perMinute((int) config('http.admin_rate_limit', 600))->by($request->ip()));
        }

        if ($limiter->limiter('admin-login') === null) {
            $limiter->for('admin-login', static fn (Request $request): Limit => Limit::perMinute((int) config('admin.login_attempts', 5))->by($request->ip()));
        }
    }

    /**
     * Группа middleware «admin»: web-стек (куки, сессия, CSRF) и собственный лимитер.
     * AuthServiceProvider дописывает в группу только ResolveUser, поэтому базу ставим ПЕРЕД ним.
     * Без сессии вход невозможен (SessionGuard::login() бросает LogicException).
     * Своя группа в `http.middleware.groups.admin` целиком заменяет эту.
     */
    private function registerMiddlewareGroup(): void
    {
        if (config('http.middleware.groups.admin') !== null) {
            return;
        }

        $this->make(MiddlewareRegistry::class)->prependToGroup('admin', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            VerifyCsrfToken::class,
            'throttle:admin',
            SubstituteBindings::class,
        ]);
    }
}
