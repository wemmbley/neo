<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin;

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

    public function __construct(public readonly Request $request, public readonly Registry $registry) {}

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
            'table' => __('admin::ui.table'),
            'operators' => __('admin::ui.operators'),
            'actions' => __('admin::ui.actions'),
            'select' => __('admin::ui.select'),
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

    /** Шаблон каркаса с учётом замены из UI-директории (app/Admin/UI/Partials): `$admin->view('partials.toolbar')`. */
    public function view(string $name): string
    {
        return UI::partial('admin::' . $name);
    }

    /**
     * Верхняя панель: ссылка на сайт, свои ссылки слева и справа (admin.toolbar).
     *
     * @return array{site: ?array<string, string>, links: list<array<string, string>>, right: list<array<string, string>>}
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

        return [
            'site' => $site === false ? null : $link($site),
            'links' => array_values(array_filter(array_map($link, (array) ($config['links'] ?? [])))),
            'right' => array_values(array_filter(array_map($link, (array) ($config['right'] ?? [])))),
        ];
    }

    /**
     * Меню: отсеки (заголовок + отступ), в них ссылки и выпадающие группы любой вложенности.
     * Дашборд и ресурсы без `$section` идут в безымянном отсеке сверху. Группа — `$group` ресурса;
     * 'Пользователи/Доступ' даёт группу в группе (глубина не ограничена). Отсек и группа появляются
     * на месте своего первого ресурса. Показывается только доступное пользователю. Заодно проверяет поля всех
     * ресурсов: ошибка в объявлении поля (например, несуществующая связь) падает сразу.
     *
     * Отсек: title (?string), items (узлы). Ссылка: type=link, label, url, icon, active, badge ([text, class] или null), badged.
     * Группа: type=group, title, icon, active (внутри открытая страница), badged (где-то внутри есть бейдж), dot (классы цвета маячка или null), items (узлы).
     *
     * @return list<array{title: ?string, items: list<array<string, mixed>>}>
     */
    public function menu(): array
    {
        $path = '/' . trim($this->request->path(), '/');
        $sections = [];

        if ($this->registry->dashboard() !== null) {
            $sections[''] = ['title' => null, 'key' => '', 'auto' => -1, 'explicit' => null, 'items' => [[
                'type' => 'link', 'label' => (string) __('admin::ui.menu.dashboard'), 'url' => $this->url('dashboard'), 'icon' => 'fa-solid fa-gauge',
                'active' => $path === $this->url('dashboard'), 'badge' => null, 'sort' => -1,
            ]]];
        }

        foreach ($this->registry->resources() as $slug => $class) {
            $instance = new $class();
            $instance->leaves(new ResourceRequest($this->request));

            if (!$this->can('viewAny', $class)) {
                continue;
            }

            $url = $this->url($slug);
            $item = [
                'type' => 'link', 'label' => $class::pluralLabel(), 'url' => $url, 'icon' => $class::$icon,
                'active' => $path === $url || str_starts_with($path, $url . '/'),
                'badge' => $this->badge($instance, $class),
                'sort' => $class::$order,
            ];

            $title = trim((string) $class::$section);
            $sections[$title] ??= ['title' => $title === '' ? null : UI::text($title), 'key' => $title, 'auto' => $class::$order, 'explicit' => null, 'items' => []];
            $sections[$title]['auto'] = min($sections[$title]['auto'], $class::$order);
            $class::$sectionOrder !== null && $sections[$title]['explicit'] = min($sections[$title]['explicit'] ?? PHP_INT_MAX, $class::$sectionOrder);

            $groups = array_values(array_filter(
                array_map('trim', explode('/', (string) $class::$group)),
                static fn (string $part): bool => $part !== '',
            ));

            $this->place($sections[$title]['items'], $groups, $item, $class::$groupIcon, $class::$order, $class::$groupOrder);
        }

        if ($this->canMonitor()) {
            $system = (string) __('admin::ui.menu.system');
            $sections[$system] ??= ['title' => $system, 'key' => $system, 'auto' => 10000, 'explicit' => null, 'items' => []];
            $sections[$system]['items'][] = [
                'type' => 'link', 'label' => (string) __('admin::ui.menu.monitoring'), 'url' => $this->url('monitoring'),
                'icon' => 'fa-solid fa-chart-line', 'active' => false, 'badge' => null, 'target' => '_blank', 'sort' => 0,
            ];
        }

        foreach ($sections as &$section) {
            $section['items'] = $this->seal($section['items']);
        }
        unset($section);

        # Порядок отсеков: безымянный первым, затем список admin.menu.sections, затем $sectionOrder / порядок ресурсов.
        $configured = array_flip(array_map('strval', array_values((array) config('admin.menu.sections', []))));

        $sections = array_values($sections);
        usort($sections, static function (array $a, array $b) use ($configured): int {
            $rank = static fn (array $s): int => $s['key'] === '' ? -100000 : (isset($configured[$s['key']]) ? -1000 + $configured[$s['key']] : ($s['explicit'] ?? $s['auto']));

            return $rank($a) <=> $rank($b);
        });

        return $sections;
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

    /** Кладёт ссылку в нужную группу дерева, создавая недостающие группы по пути. */
    private function place(array &$nodes, array $groups, array $item, ?string $icon, int $order = 100, ?int $groupOrder = null): void
    {
        if ($groups === []) {
            $nodes[] = $item;

            return;
        }

        $title = UI::text((string) array_shift($groups));
        $found = null;

        foreach ($nodes as $i => $node) {
            if ($node['type'] === 'group' && $node['title'] === $title) {
                $found = $i;
                break;
            }
        }

        if ($found === null) {
            $nodes[] = ['type' => 'group', 'title' => $title, 'icon' => null, 'active' => false, 'badged' => false, 'dot' => null, 'auto' => $order, 'explicit' => null, 'items' => []];
            $found = array_key_last($nodes);
        }

        $nodes[$found]['auto'] = min($nodes[$found]['auto'], $order);
        $groupOrder !== null && $nodes[$found]['explicit'] = min($nodes[$found]['explicit'] ?? PHP_INT_MAX, $groupOrder);

        # Иконка группы ($groupIcon) относится к самой глубокой группе пути ресурса.
        $groups === [] && $nodes[$found]['icon'] ??= $icon;

        $this->place($nodes[$found]['items'], $groups, $item, $icon, $order, $groupOrder);
    }

    /**
     * Считает у групп active / badged и иконку по умолчанию (иконка первого вложенного пункта), снизу вверх.
     *
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    private function seal(array $nodes): array
    {
        foreach ($nodes as &$node) {
            if ($node['type'] === 'link') {
                $node['badged'] = $node['badge'] !== null;
                $node['dot'] = $node['badge']['dot'] ?? null;
                continue;
            }

            $node['items'] = $this->seal($node['items']);
            $node['active'] = in_array(true, array_column($node['items'], 'active'), true);
            $node['badged'] = in_array(true, array_column($node['items'], 'badged'), true);
            $node['dot'] = array_values(array_filter(array_column($node['items'], 'dot')))[0] ?? null;
            $node['icon'] ??= $node['items'][0]['icon'] ?? 'fa-solid fa-folder';
            $node['sort'] = $node['explicit'] ?? $node['auto'];
        }
        unset($node);

        usort($nodes, static fn (array $a, array $b): int => ($a['sort'] ?? 100) <=> ($b['sort'] ?? 100));

        return $nodes;
    }

    /**
     * Бейдж пункта: [text, class] или null. Цвет: из самого badge() -> Resource::$badgeClass -> admin.menu.badge_class.
     * Сбой подсчёта не должен ронять всю админку, поэтому вне debug бейдж просто не показывается.
     *
     * @return array{text: string, class: string, dot: ?string}|null
     */
    private function badge(Resource $resource, string $class): ?array
    {
        try {
            $value = $resource->badge();
        } catch (\Throwable $e) {
            if ((bool) config('app.debug', false)) {
                throw $e;
            }

            return null;
        }

        $color = null;

        if (is_array($value)) {
            $color = $value['class'] ?? null;
            $value = $value['text'] ?? ($value[0] ?? null);
        }

        if ($value === null || $value === false || $value === '') {
            return null;
        }

        $dot = $class::$badgeDot ?? (bool) config('admin.menu.dot.enabled', true);

        return [
            'text' => (string) $value,
            'class' => (string) ($color ?? $class::$badgeClass ?? config('admin.menu.badge_class', 'bg-[#2d7ff9]/10 text-[#2d7ff9]')),
            'dot' => $dot ? (string) ($class::$badgeDotClass ?? config('admin.menu.dot.class', 'bg-[#2d7ff9]')) : null,
        ];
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

    public function nextWidgetId(): string
    {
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
