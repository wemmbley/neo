<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin;

use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Network\Http\Request;
use Neo\Presentation\Admin\Console\AdminFlushCommand;
use Neo\Presentation\Admin\Http\AdminController;
use Neo\Presentation\Admin\Http\AuthController;
use Neo\Presentation\Admin\Query\DataTableQuery;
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

        $this->commands([AdminFlushCommand::class]);
    }

    public function boot(): void
    {
        if (config('view.namespaces.admin') === null) {
            config(['view.namespaces.admin' => __DIR__ . '/Views']);
        }

        $limiter = $this->make(RateLimiter::class);

        if ($limiter->limiter('admin-login') === null) {
            $limiter->for('admin-login', static fn (Request $request): Limit => Limit::perMinute((int) config('admin.login_attempts', 5))->by($request->ip()));
        }
    }
}
