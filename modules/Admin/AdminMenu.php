<?php

declare(strict_types=1);

namespace Modules\Admin;

use Modules\Admin\Menu\MenuItem;
use Modules\Admin\Menu\MenuList;
use Modules\Admin\Menu\MenuNode;
use Modules\Admin\Menu\MenuSection;
use Modules\Admin\Plugins\PluginManager;

/**
 * Всё про боковое меню в одном файле.
 *
 * Структуру задаёт приложение: класс из `admin.menu.class` (по умолчанию App\Admin\AdminMenu) наследует
 * этот и возвращает отсеки из sections(). Если такого класса нет, ресурсы просто идут списком под дашбордом.
 *
 *     class AdminMenu extends \Modules\Admin\AdminMenu
 *     {
 *         public function sections(): array
 *         {
 *             return [MenuSection::make('Безопасность', fn () => [MenuItem::make('Роли', RoleResource::class)])];
 *         }
 *     }
 *
 * Сама вёрстка — Views/Menu/Menu.blade.php; заменяется файлом {admin.ui}/Menu/Menu.blade.php.
 */
class AdminMenu
{
    /** @var array<class-string, self> */
    private static array $instances = [];

    /** @var array<string, array{label: string, plural: string}>|null ресурс => названия (из fluent-цепочки) */
    private static ?array $meta = null;

    /** @var list<\Closure(): list<MenuSection>> отсеки, которые добавляют модули (CMS и др.) */
    private static array $extensions = [];

    /** @return list<MenuSection> */
    public function sections(): array
    {
        return [];
    }

    /**
     * Модуль добавляет в меню свои отсеки, не трогая класс меню приложения. Отсеки идут после отсеков приложения.
     * Ресурсы из добавленных отсеков перестают попадать в безымянный отсек «auto».
     *
     * @param \Closure(): list<MenuSection> $sections
     */
    public static function extend(\Closure $sections): void
    {
        self::$extensions[] = $sections;
        self::$meta = null;
    }

    /** Отсеки приложения + отсеки модулей. @return list<MenuSection> */
    public static function allSections(): array
    {
        $all = self::current()->sections();

        foreach (self::$extensions as $extension) {
            array_push($all, ...$extension());
        }

        return $all;
    }

    /** Меню приложения (класс из config admin.menu.class или пустое). */
    public static function current(): self
    {
        $class = config('admin.menu.class');
        $class = is_string($class) && class_exists($class) && is_subclass_of($class, self::class) ? $class : self::class;

        return self::$instances[$class] ??= new $class();
    }

    /** Названия ресурса из меню: label / plural. Описание меню статично, поэтому читается один раз на процесс. */
    public static function meta(string $resource): ?array
    {
        if (self::$meta === null) {
            self::$meta = [];
            $walk = static function (array $nodes) use (&$walk): void {
                foreach ($nodes as $node) {
                    if ($node instanceof MenuList) {
                        $walk($node->nodes());
                    } elseif ($node instanceof MenuItem && $node->resource !== null) {
                        self::$meta[$node->resource] ??= [
                            'label' => (string) ($node->singular ?? $node->label),
                            'plural' => (string) ($node->pluralLabel ?? $node->label),
                        ];
                    }
                }
            };

            foreach (self::allSections() as $section) {
                $walk($section->nodes());
            }
        }

        return self::$meta[ltrim($resource, '\\')] ?? null;
    }

    public static function flush(): void
    {
        self::$instances = [];
        self::$meta = null;
        self::$extensions = [];
    }

    /**
     * Меню для шаблона. Показывается только доступное пользователю; пустые списки и отсеки скрываются.
     * Заодно проверяет поля всех ресурсов: ошибка в объявлении (несуществующая связь) падает сразу.
     *
     * Отсек: title (?string), items. Ссылка: type=link, label, icon (html), url, active, badge ([text, class] | null), badged, dot, target.
     * Список: type=group, title, icon (html), active, badged, dot (классы маячка | null), slot, pos, items.
     * Пункты и списки внутри списка встают по pos (MenuNode::position()); списки с одним slot сливаются в один.
     *
     * @return list<array{title: ?string, items: list<array<string, mixed>>}>
     */
    public static function build(Admin $admin): array
    {
        $registry = $admin->registry;
        $path = '/' . trim($admin->request->path(), '/');
        $ctx = ['admin' => $admin, 'path' => $path, 'listed' => []];

        foreach ($registry->resources() as $class) {
            (new $class())->leaves(new ResourceRequest($admin->request));
        }

        # Дашборд всегда первый: выпадающий список «Дашборд» (Главная, Обновления), как в WordPress.
        $head = [];
        $ordered = [];
        $seq = 0;

        $dash = [];

        if ($registry->dashboard() !== null) {
            $dash[] = [
                'type' => 'link', 'label' => (string) __('admin::ui.menu.home'), 'url' => $admin->url('dashboard'),
                'icon' => '<i class="fa-solid fa-house"></i>', 'active' => $path === $admin->url('dashboard'),
                'badge' => null, 'badged' => false, 'dot' => null, 'target' => null, 'pos' => 10,
            ];
        }

        $dash[] = [
            'type' => 'link', 'label' => (string) __('admin::ui.menu.updates'), 'url' => $admin->url('updates'),
            'icon' => '<i class="fa-solid fa-arrows-rotate"></i>', 'active' => $path === $admin->url('updates'),
            'badge' => null, 'badged' => false, 'dot' => null, 'target' => null, 'pos' => 20,
        ];

        $head[] = ['title' => null, 'items' => [[
            'type' => 'group', 'title' => (string) __('admin::ui.menu.dashboard'), 'icon' => '<i class="fa-solid fa-gauge"></i>',
            'active' => in_array(true, array_column($dash, 'active'), true), 'badged' => false, 'dot' => null,
            'slot' => null, 'pos' => 50, 'items' => $dash,
        ]]];

        foreach (self::allSections() as $section) {
            $items = self::nodes($section->nodes(), $ctx);

            if ($items !== []) {
                $ordered[] = [$section->order, $seq++, ['title' => $section->label === null ? null : UI::text($section->label), 'items' => $items]];
            }
        }

        # Ресурсы, которых нет в описании меню, не пропадают: идут безымянным отсеком (admin.menu.auto = false отключает).
        if ((bool) config('admin.menu.auto', true)) {
            $rest = [];

            foreach ($registry->resources() as $class) {
                if (!isset($ctx['listed'][$class])) {
                    $rest[] = MenuItem::make($class::label(), $class);
                }
            }

            $items = self::nodes($rest, $ctx);
            $items !== [] && $ordered[] = [90, $seq++, ['title' => null, 'items' => $items]];
        }

        # Отсеки плагинов (маркетинг, очереди, мониторинг): пункты дают включённые плагины, каждый со своим правом.
        foreach (PluginManager::menuSections($admin) as $order => $section) {
            $ordered[] = [$order, $seq++, $section];
        }

        if (PluginManager::all() === [] && $admin->canMonitor()) {
            # Плагины выключены: прежний пункт «Система → Мониторинг» с переходом на демон serve:monitor.
            $ordered[] = [100, $seq++, ['title' => null, 'items' => [self::systemGroup([[
                'type' => 'link', 'label' => (string) __('admin::ui.menu.monitoring'), 'url' => $admin->url('monitoring'),
                'icon' => '<i class="fa-solid fa-chart-line"></i>', 'active' => false, 'badge' => null, 'badged' => false,
                'dot' => null, 'target' => '_blank', 'pos' => 20,
            ]])]]];
        }

        usort($ordered, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return self::finish([...$head, ...array_column($ordered, 2)]);
    }

    /**
     * Группа «Система» для узлов из плагинов и запасных пунктов. Сливается со списком `system` из других модулей.
     *
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    public static function systemGroup(array $items): array
    {
        return [
            'type' => 'group', 'title' => (string) __('admin::ui.menu.system'), 'icon' => '<i class="fa-solid fa-gear"></i>',
            'active' => in_array(true, array_column($items, 'active'), true), 'badged' => false, 'dot' => null,
            'slot' => 'system', 'pos' => 50, 'items' => $items,
        ];
    }

    /**
     * Сборка итогового дерева: отсеки без заголовка идут одним списком, списки с общим слотом сливаются в один,
     * а внутри списка пункты встают по position().
     *
     * @param list<array{title: ?string, items: list<array<string, mixed>>}> $sections
     * @return list<array{title: ?string, items: list<array<string, mixed>>}>
     */
    private static function finish(array $sections): array
    {
        $out = [];
        $plain = null;

        foreach ($sections as $section) {
            if ($section['title'] === null) {
                if ($plain === null) {
                    $out[] = ['title' => null, 'items' => []];
                    $plain = array_key_last($out);
                }

                array_push($out[$plain]['items'], ...$section['items']);
            } else {
                $out[] = $section;
            }
        }

        foreach ($out as $i => $section) {
            $out[$i]['items'] = self::merge($section['items'], 0);
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    private static function merge(array $nodes, int $depth): array
    {
        $out = [];
        $slots = [];

        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'group') {
                $slot = $node['slot'] ?? null;

                if ($slot !== null && isset($slots[$slot])) {
                    $at = $slots[$slot];
                    array_push($out[$at]['items'], ...$node['items']);
                    $out[$at]['active'] = $out[$at]['active'] || $node['active'];
                    $out[$at]['badged'] = $out[$at]['badged'] || $node['badged'];
                    $out[$at]['dot'] ??= $node['dot'];

                    continue;
                }

                $slot !== null && $slots[$slot] = count($out);
            }

            $out[] = $node;
        }

        foreach ($out as $i => $node) {
            if (($node['type'] ?? '') === 'group') {
                $out[$i]['items'] = self::merge($node['items'], $depth + 1);
            }
        }

        # Первый уровень идёт в порядке отсеков; внутри списков порядок задаёт position().
        if ($depth > 0) {
            $keyed = [];

            foreach ($out as $i => $node) {
                $keyed[] = [(int) ($node['pos'] ?? 50), $i, $node];
            }

            usort($keyed, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $out = array_column($keyed, 2);
        }

        return $out;
    }

    /**
     * @param list<MenuNode> $nodes
     * @return list<array<string, mixed>>
     */
    private static function nodes(array $nodes, array &$ctx): array
    {
        $out = [];

        foreach ($nodes as $node) {
            $built = $node instanceof MenuList ? self::group($node, $ctx) : self::link($node, $ctx);
            $built !== null && $out[] = $built;
        }

        return $out;
    }

    private static function group(MenuList $list, array &$ctx): ?array
    {
        $items = self::nodes($list->nodes(), $ctx);

        if ($items === []) {
            return null;
        }

        $badged = in_array(true, array_column($items, 'badged'), true);
        $notificate = $list->notificate ?? (bool) config('admin.menu.dot.enabled', true);

        return [
            'type' => 'group', 'title' => UI::text((string) $list->label),
            'icon' => $list->iconHtml('fa-solid fa-folder'),
            'active' => in_array(true, array_column($items, 'active'), true),
            'badged' => $badged,
            'dot' => $notificate && $badged ? (string) config('admin.menu.dot.class', 'bg-[#2d7ff9]') : null,
            'slot' => $list->slot, 'pos' => $list->position,
            'items' => $items,
        ];
    }

    private static function link(MenuNode $node, array &$ctx): ?array
    {
        if (!$node instanceof MenuItem) {
            return null;
        }

        $admin = $ctx['admin'];
        $label = UI::text((string) $node->label);

        if ($node->resource === null) {
            return [
                'type' => 'link', 'label' => $label, 'url' => (string) $node->url, 'icon' => $node->iconHtml('fa-solid fa-link'),
                'active' => false, 'badge' => null, 'badged' => false, 'dot' => null, 'target' => $node->target, 'pos' => $node->position,
            ];
        }

        $class = $node->resource;

        if ($admin->registry->find($class::slug()) !== $class) {
            return null;
        }

        $ctx['listed'][$class] = true;

        if (!$admin->can('viewAny', $class)) {
            return null;
        }

        $url = $admin->url($class::slug());
        $badge = $node->badge ? self::badge(new $class(), $class, $node) : null;

        return [
            'type' => 'link', 'label' => $label, 'url' => $node->url ?? $url, 'icon' => $node->iconHtml('fa-solid fa-table-list'),
            'active' => $ctx['path'] === $url || str_starts_with($ctx['path'], $url . '/'),
            'badge' => $badge, 'badged' => $badge !== null, 'dot' => null, 'target' => $node->target, 'pos' => $node->position,
        ];
    }

    /**
     * Бейдж: [text, class] или null. Значение — Resource::badge(), цвет: из badge() -> MenuItem::badgeClass() -> Resource::$badgeClass -> admin.menu.badge_class.
     * Сбой подсчёта не должен ронять админку: вне debug бейдж просто не показывается.
     */
    private static function badge(Resource $resource, string $class, MenuItem $item): ?array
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

        return [
            'text' => (string) $value,
            'class' => (string) ($color ?? $item->badgeClass ?? $class::$badgeClass ?? config('admin.menu.badge_class', 'bg-[#2d7ff9]/10 text-[#2d7ff9]')),
        ];
    }
}
