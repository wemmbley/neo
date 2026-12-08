<?php

declare(strict_types=1);

namespace Modules\Admin;

use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Состояние одного запроса админки: пользователь, меню, адреса, права и диапазон дашборда.
 * Создаётся контроллером на каждый запрос (в долгоживущем процессе общего состояния быть не должно)
 * и передаётся в шаблоны как $admin.
 */
final class Admin
{
    private int $widgetSeq = 0;

    /** @var array<string, string> */
    private array $widgetBag = [];

    private ?string $range = null;

    /** @var array<string, Range>|null */
    private ?array $ranges = null;

    /** @var array<string, string> */
    private array $widgetClasses = [];

    public function __construct(public readonly Request $request, public readonly Registry $registry)
    {
        $this->applyLocale();
    }

    /** Язык админки из сессии (переключатель в шапке). Контекст запроса: другим пользователям язык не меняется. */
    private function applyLocale(): void
    {
        $code = (string) session('admin_locale', '');

        if ($code !== '' && isset($this->locales()[$code])) {
            kernel(\Neo\Information\Lang\LangProcessor::class)->setLocale($code);
        }
    }

    /**
     * Доступные языки интерфейса (config admin.locales): код => label, flag; плюс признак текущего.
     *
     * @return array<string, array{code: string, label: string, flag: string, active: bool}>
     */
    public function locales(): array
    {
        $current = $this->locale();
        $out = [];

        foreach ((array) config('admin.locales', []) as $code => $item) {
            $item = (array) $item;
            $out[(string) $code] = [
                'code' => (string) $code,
                'label' => (string) ($item['label'] ?? strtoupper((string) $code)),
                'flag' => (string) ($item['flag'] ?? $code),
                'active' => (string) $code === $current,
            ];
        }

        return $out;
    }

    /** Текущий язык как запись списка locales() (для флажка в шапке). */
    public function currentLocale(): array
    {
        return $this->locales()[$this->locale()] ?? ['code' => $this->locale(), 'label' => strtoupper($this->locale()), 'flag' => $this->locale(), 'active' => true];
    }

    /** @return array{items: list<array<string, mixed>>, unread: int} */
    public function notifications(): array
    {
        return Notifications::summary($this);
    }

    public function title(): string
    {
        return (string) config('admin.title', 'Admin');
    }

    public function url(string $path = ''): string
    {
        $base = '/' . trim((string) config('admin.url', 'admin'), '/');

        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }

    public function user(): mixed
    {
        return $this->request->user(config('admin.guard'));
    }

    /** Ресурс разрешён пользователю: политика модели, а без неё достаточно доступа в админку. */
    public function can(string $ability, string $resource, ?Model $record = null): bool
    {
        $model = $resource::modelClass();

        if (!gate()->hasPolicy($model)) {
            return true;
        }

        # Проверка ресурса (список/кнопки) использует *Any; запись — обычную способность.
        if ($record === null) {
            $ability = match ($ability) {
                'view' => 'viewAny',
                'update' => 'updateAny',
                'delete', 'restore', 'forceDelete' => 'deleteAny',
                default => $ability,
            };
        } elseif (in_array($ability, ['restore', 'forceDelete'], true)) {
            $ability = 'delete';
        }

        return gate()->allows($ability, $record ?? $model);
    }

    /**
     * Строки интерфейса для клиентского кода (JS) и шаблонов страниц.
     *
     * @return array<string, mixed>
     */
    public function jsLang(): array
    {
        return [
            'common' => __('admin::ui.common'),
            'dash' => __('admin::ui.dash'),
            'table' => __('admin::ui.table'),
            'operators' => __('admin::ui.operators'),
            'actions' => __('admin::ui.actions'),
            'select' => __('admin::ui.select'),
            'gallery' => __('admin::ui.gallery'),
            'dzFiles' => __('admin::ui.dz_files'),
            'dzEditor' => __('admin::ui.dz_editor'),
        ];
    }

    /** Текущий язык интерфейса (ru, en, ua): для <html lang>. */
    public function locale(): string
    {
        return kernel(\Neo\Information\Lang\LangProcessor::class)->getLocale();
    }

    /** Адрес файла из public/Resources с версией по времени изменения: после обновления JS браузер не берёт его из кэша. */
    public function asset(string $path): string
    {
        $file = base_path('public/Resources/' . ltrim($path, '/'));

        return resource($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
    }

    /**
     * Шаблон каркаса с учётом замены из UI-директории: `$admin->view('Menu.Toolbar')` берёт {admin.ui}/Menu/Toolbar.blade.php,
     * если он есть, иначе встроенный admin::Menu.Toolbar. Так заменяется любой шаблон каркаса.
     */
    public function view(string $name): string
    {
        $base = 'admin::' . $name;
        $own = UI::view($base);

        # 1) замена из UI-директории приложения, 2) шаблон выбранной темы, 3) базовый.
        if ($own !== $base) {
            return $own;
        }

        $theme = $this->theme();
        $path = str_replace('.', '/', $name);
        $dir = ucfirst($theme);

        $themed = 'admin::Themes.' . $dir . '.' . $name;
        $ownTheme = UI::view($themed);

        if ($ownTheme !== $themed) {
            return $ownTheme;
        }

        if (is_file(__DIR__ . '/Views/Themes/' . $dir . '/' . $path . '.blade.php')) {
            return $themed;
        }

        return $base;
    }

    private ?string $theme = null;

    /** Код темы админки текущего пользователя (gutenberg, light). */
    public function theme(): string
    {
        return $this->theme ??= Theme::resolve($this->request);
    }

    /** @return array<string, array{code: string, label: string, icon: string, active: bool}> */
    public function themes(): array
    {
        $current = $this->theme();

        return array_map(static fn (array $t): array => $t + ['active' => $t['code'] === $current], Theme::all());
    }

    /**
     * Верхняя панель (данные для Menu/Toolbar): ссылка на сайт, свои ссылки слева и справа (admin.toolbar).
     *
     * @return array{add: list<array<string, string>>, site: ?array<string, string>, links: list<array<string, string>>, right: list<array<string, string>>}
     */
    public function toolbar(): array
    {
        $config = (array) config('admin.toolbar', []);
        $link = static function (mixed $item): ?array {
            if (!is_array($item) || !isset($item['url'])) {
                return null;
            }

            return [
                'label' => UI::text((string) ($item['label'] ?? $item['url'])),
                'url' => (string) $item['url'],
                'icon' => (string) ($item['icon'] ?? ''),
                'target' => (string) ($item['target'] ?? ''),
            ];
        };

        $site = $config['site'] ?? ['label' => 'admin::ui.toolbar.site', 'url' => '/', 'icon' => 'fa-solid fa-arrow-up-right-from-square', 'target' => '_blank'];

        # Выпадающий список «Добавить» (admin.toolbar.add): элементы ['label', 'url', 'icon']. Модули дописывают сюда свои пункты.
        # Пункт с ключом 'permission' показывается только тем, у кого есть это право.
        $viewer = null;

        try {
            $viewer = request()->user((config('admin.guard') ?: null));
        } catch (\Throwable) {
        }

        $add = array_values(array_filter(array_map(
            static fn (mixed $item): ?array => is_array($item) && isset($item['permission']) && ($viewer === null || !$viewer->hasPermissionTo((string) $item['permission'])) ? null : $link($item),
            (array) ($config['add'] ?? []),
        )));

        return [
            'add' => $add,
            'site' => $site === false ? null : $link($site),
            'links' => array_values(array_filter(array_map($link, (array) ($config['links'] ?? [])))),
            'right' => array_values(array_filter(array_map($link, (array) ($config['right'] ?? [])))),
        ];
    }

    /**
     * Боковое меню (структуру задаёт AdminMenu приложения, см. Modules\\Admin\\AdminMenu).
     *
     * @return list<array{title: ?string, items: list<array<string, mixed>>}>
     */
    public function menu(): array
    {
        return AdminMenu::build($this);
    }

    /** Есть ли у пользователя право на мониторинг сайта (admin.monitoring). */
    public function canMonitor(): bool
    {
        $permission = (string) config('admin.monitoring.permission', 'monitoring.view');
        $user = $this->user();

        return (bool) config('admin.monitoring.enabled', true)
            && $permission !== ''
            && $user !== null
            && method_exists($user, 'hasPermissionTo')
            && $user->hasPermissionTo($permission);
    }

    # ---------------------------------------------------------------- диапазон дашборда

    /** Есть ли у дашборда выборка периода (метод range()). */
    public function hasRanges(): bool
    {
        return $this->ranges() !== [];
    }

    /**
     * Периоды дашборда: ключ => Range. Пусто, если у дашборда нет метода range().
     *
     * @return array<string, Range>
     */
    public function ranges(): array
    {
        if ($this->ranges !== null) {
            return $this->ranges;
        }

        $dashboard = $this->registry->dashboard();
        $out = [];

        if ($dashboard !== null && method_exists($dashboard, 'range')) {
            foreach ((new $dashboard())->range() as $key => $item) {
                $range = $item instanceof Range ? $item : Range::parse((string) $key, (string) $item);
                $out[$range->key] = $range;
            }
        }

        return $this->ranges = $out;
    }

    /** Ключ текущего периода ('all', если у дашборда нет range()). */
    public function range(): string
    {
        if ($this->range !== null) {
            return $this->range;
        }

        $ranges = $this->ranges();

        if ($ranges === []) {
            return $this->range = 'all';
        }

        $asked = (string) $this->request->query('range', '');

        if (isset($ranges[$asked])) {
            return $this->range = $asked;
        }

        foreach ($ranges as $key => $range) {
            if ($range->default) {
                return $this->range = (string) $key;
            }
        }

        return $this->range = (string) array_key_first($ranges);
    }

    /** С какого периода переключились (параметр `from`), null при первой отрисовке. */
    public function previousRange(): ?string
    {
        $from = (string) $this->request->query('from', '');

        return $from !== '' && $from !== $this->range() && isset($this->ranges()[$from]) ? $from : null;
    }

    /** Текущий период (для пустого списка — «всё время»). */
    public function currentRange(): Range
    {
        return $this->ranges()[$this->range()] ?? Range::all();
    }

    /** Подпись текущего диапазона («7 дней»). */
    public function rangeLabel(): string
    {
        return $this->currentRange()->label;
    }

    /** Начало периода: Y-m-d H:i:s. */
    public function from(): string
    {
        return $this->currentRange()->bounds()[0];
    }

    /** Конец периода: Y-m-d H:i:s. */
    public function to(): string
    {
        return $this->currentRange()->bounds()[1];
    }

    # ---------------------------------------------------------------- виджеты

    public function nextWidgetId(?string $key = null): string
    {
        # Идентификатор по ключу виджета, а не по номеру: администратор переставляет виджеты, и номера на странице
        # перестали бы совпадать с теми, что отдаёт сервер при смене периода. Повторный ключ получает номер.
        if ($key !== null && $key !== '' && !isset($this->widgetBag['k-' . $key])) {
            return 'k-' . $key;
        }

        return 'w' . (++$this->widgetSeq);
    }

    public function rememberWidget(string $id, string $html, string $classes = ''): void
    {
        $this->widgetBag[$id] = $html;
        $this->widgetClasses[$id] = $classes;
    }

    /** @return array<string, string> классы обёрток виджетов (они тоже могут меняться по событиям) */
    public function renderedWidgetClasses(): array
    {
        return $this->widgetClasses;
    }

    /** @return array<string, string> */
    public function renderedWidgets(): array
    {
        return $this->widgetBag;
    }
}
