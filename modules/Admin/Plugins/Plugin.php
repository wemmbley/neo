<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins;

use Modules\Admin\Admin;
use Modules\Admin\Plugins\Workspace\Workspace;
use Neo\Network\Http\Request;

/**
 * Плагин админки: самостоятельная страница раздела «Мониторинг» (меню, маршруты, личная раскладка).
 *
 * Плагины подключаются в config admin.plugins и отключаются там же:
 *
 *     'plugins' => ['analytics' => false]                       // выключить совсем
 *     'plugins' => ['logs' => ['storage' => 'cookie']]          // поменять настройку
 *     'plugins' => ['my' => ['class' => MyPlugin::class]]       // подключить свой плагин
 *
 * Отключённый плагин не создаёт маршрутов, пункта меню и не слушает события: его код не исполняется.
 */
abstract class Plugin
{
    private ?Request $currentRequest = null;

    /** Запрос, для которого собирается страница: вкладки могут зависеть от пользователя. */
    public function withRequest(Request $request): static
    {
        $this->currentRequest = $request;

        return $this;
    }

    protected function currentRequest(): ?Request
    {
        return $this->currentRequest;
    }

    /** Короткий латинский идентификатор: часть адреса и ключ настроек. */
    abstract public function id(): string;

    /** Подпись в меню (уже переведённая). */
    abstract public function label(): string;

    /** Класс иконки Font Awesome. */
    abstract public function icon(): string;

    /** Страницы плагина: маршруты внутри группы админки (сессия, CSRF, проверка доступа). Порядок: до «/{resource}». */
    abstract public function routes(): void;

    /** Вкладки и виджеты страницы: то, что администратор может скрывать, добавлять и переставлять. */
    abstract public function workspace(): Workspace;

    /** Настройки по умолчанию; переопределяются в config admin.plugins.<id>. */
    public function defaults(): array
    {
        return [];
    }

    /**
     * Отсек бокового меню, в котором живёт пункт плагина: monitoring (по умолчанию), marketing или queues.
     * Отсеки и их порядок описывает PluginManager::SECTIONS; свой плагин может назвать новый отсек в config admin.plugins.<id>.section.
     */
    public function section(): string
    {
        return (string) $this->settings('section', 'monitoring');
    }

    /** Порядок пункта в меню: меньше — выше. */
    public function order(): int
    {
        return 100;
    }

    /** Вызывается один раз при старте приложения у включённого плагина (слушатели событий, лимитеры). */
    public function boot(): void {}

    /** Публичные маршруты вне админки (приём событий аналитики): без сессии и CSRF, защита на самом плагине. */
    public function publicRoutes(): void {}

    /**
     * Узлы меню в формате AdminMenu::build (ссылка или группа). По умолчанию одна ссылка на страницу плагина.
     *
     * @return list<array<string, mixed>>
     */
    public function menu(Admin $admin, string $path): array
    {
        return [$this->link($this->label(), $this->url(), $this->icon(), $path)];
    }

    public function settings(string $key, mixed $default = null): mixed
    {
        $own = config('admin.plugins.' . $this->id());

        if (is_array($own) && array_key_exists($key, $own)) {
            return $own[$key];
        }

        return $this->defaults()[$key] ?? $default;
    }

    public function enabled(): bool
    {
        $own = config('admin.plugins.' . $this->id());

        if (is_bool($own)) {
            return $own;
        }

        return filter_var($this->settings('enabled', true), FILTER_VALIDATE_BOOL);
    }

    /** Право на плагин. Пустое значение — достаточно доступа в админку. */
    public function permission(): string
    {
        return (string) $this->settings('permission', config('admin.monitoring.permission', 'monitoring.view'));
    }

    public function can(Admin $admin): bool
    {
        $permission = $this->permission();

        if ($permission === '') {
            return true;
        }

        $user = $admin->user();

        return $user !== null && method_exists($user, 'hasPermissionTo') && $user->hasPermissionTo($permission);
    }

    /** Где хранить личную раскладку: database (таблица admin_user_layouts) или cookie (браузер администратора). */
    public function storage(): string
    {
        return $this->settings('storage', 'database') === 'cookie' ? 'cookie' : 'database';
    }

    /** Адрес страницы плагина: /admin/monitoring/<id>[/<path>]. */
    public function url(string $path = ''): string
    {
        $base = '/' . trim((string) config('admin.url', 'admin'), '/') . '/monitoring/' . $this->id();

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }

    /** Перевод из файла Lang/*\/Plugins.php: __('monitor::plugins.<id>.<key>'). */
    public function t(string $key, array $replace = []): string
    {
        return (string) __('monitor::plugins.' . $this->id() . '.' . $key, $replace);
    }

    /** @return array<string, mixed> */
    protected function link(string $label, string $url, string $icon, string $path): array
    {
        return [
            'type' => 'link', 'label' => $label, 'url' => $url,
            'icon' => '<i class="' . htmlspecialchars($icon, ENT_QUOTES) . '"></i>',
            'active' => $path === $url || str_starts_with($path, $url . '/'),
            'badge' => null, 'badged' => false, 'dot' => null, 'target' => null,
        ];
    }
}
