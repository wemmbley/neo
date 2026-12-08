<?php

declare(strict_types=1);

namespace Modules\Admin\Http;

use InvalidArgumentException;
use Neo\Information\Persistence\ORM\Model;
use Neo\Information\Validator\Validator;
use Modules\Admin\Plugins\PluginManager;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;
use Neo\Information\Persistence\Storage\Domain\UploadedFile;
use Neo\Network\ResourceAPI\Exceptions\ResourceAPIException;
use Modules\Admin\Action;
use Modules\Admin\Admin;
use Modules\Admin\Csv\CsvPorter;
use Modules\Admin\Fields\Field;
use Modules\Admin\Fields\File;
use Modules\Admin\Fields\Aside;
use Modules\Admin\Fields\Group;
use Modules\Admin\Fields\Repeater;
use Modules\Admin\Fields\Select;
use Modules\Admin\Fields\Tab;
use Modules\Admin\Fields\Wysiwyg;
use Modules\Admin\Query\DataTableQuery;
use Modules\Admin\Notifications;
use Modules\Admin\Registry;
use Modules\Admin\Resource;
use Modules\Admin\ResourceRequest;
use Modules\Admin\Dashboard;
use Modules\Admin\Widgets\Collector;
use Modules\Admin\Widgets\DashboardLayout;
use Modules\Admin\Widgets\Node;
use Modules\Admin\Widgets\Renderable;

/** Все страницы админки: дашборд, список, форма, просмотр, удаление, массовые действия. Состояния не хранит. */
final class AdminController
{
    private const JSON = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function __construct(private readonly Registry $registry, private readonly DataTableQuery $tables) {}

    # ================================================================ дашборд

    public function dashboard(Request $request): mixed
    {
        $admin = $this->admin($request);
        $class = $this->registry->dashboard() ?? abort(404);
        $dashboard = new $class();

        return $this->page($admin, 'admin::Pages.Dashboard', [
            'title' => \Modules\Admin\UI::text($class::$title),
            'widgets' => $this->renderTree($this->dashboardTree($dashboard, $request), $admin),
            'switch' => $this->rangeSwitch($admin),
            'state' => json_encode([
                'url' => $admin->url('dashboard/widgets'),
                'layout' => $admin->url('dashboard/layout'),
                'range' => $admin->hasRanges() ? $admin->range() : null,
                'lang' => $admin->jsLang(),
            ], self::JSON),
        ]);
    }

    /**
     * Дерево дашборда: виджеты приложения + виджеты модулей (Dashboard::extend) в личном порядке администратора.
     * Одно и то же дерево собирают страница и запрос данных, поэтому идентификаторы виджетов у них совпадают.
     *
     * @return list<Renderable>
     */
    private function dashboardTree(Dashboard $dashboard, Request $request): array
    {
        $tree = Collector::collect(fn () => $dashboard->widgets());

        $extra = Collector::collect(static function (): array {
            $items = [];

            foreach (Dashboard::extensions() as $extension) {
                array_push($items, ...Collector::collect($extension));
            }

            return $items;
        });

        if ($extra !== []) {
            $adopted = false;

            foreach ($tree as $node) {
                if ($node instanceof Node && $node->adopt($extra)) {
                    $adopted = true;
                    break;
                }
            }

            # В дереве приложения нет контейнера с виджетами (или оно из одних виджетов): модули идут своей сеткой.
            if (!$adopted) {
                $grid = $this->extensionGrid($tree, $extra);
                $tree[] = $grid;
            }
        }

        $order = DashboardLayout::get($request);

        if ($order !== []) {
            foreach ($tree as $node) {
                $node instanceof Node && $node->arrange($order);
            }
        }

        return $tree;
    }

    /**
     * Виджеты без общего контейнера: все в одну сетку, чтобы их можно было переставлять между собой.
     *
     * @param list<Renderable> $tree
     * @param list<Renderable> $extra
     */
    private function extensionGrid(array &$tree, array $extra): Renderable
    {
        $loose = array_values(array_filter($tree, static fn (Renderable $r): bool => !$r instanceof Node));

        if ($loose === []) {
            return Collector::collect(static fn () => Node::make('div', static fn () => $extra)->class('grid gap-4 md:grid-cols-2 xl:grid-cols-3'))[0];
        }

        $tree = array_values(array_filter($tree, static fn (Renderable $r): bool => $r instanceof Node));

        return Collector::collect(static fn () => Node::make('div', static fn () => [...$loose, ...$extra])->class('grid gap-4 md:grid-cols-2 xl:grid-cols-3'))[0];
    }

    /** Сохранить личный порядок виджетов дашборда (JSON {"o": ["ключ", ...]}). */
    public function dashboardLayout(Request $request): mixed
    {
        $this->admin($request);

        $input = $request->json();

        if (!is_array($input)) {
            return response()->json(['message' => 'Bad layout'], 422);
        }

        $order = DashboardLayout::sanitize($input['o'] ?? []);

        try {
            DashboardLayout::put($request, $order);
        } catch (\Throwable $e) {
            kernel(\Neo\Network\Http\Contracts\ExceptionHandlerContract::class)->report($e);

            return response()->json(['message' => 'Не удалось сохранить раскладку.'], 500);
        }

        return response()->json(['ok' => true, 'layout' => ['o' => $order]]);
    }

    /** Вернуть порядок виджетов по умолчанию. */
    public function dashboardLayoutReset(Request $request): mixed
    {
        $this->admin($request);

        DashboardLayout::forget($request);

        return response()->json(['ok' => true]);
    }

    /** Только данные: перерисованные виджеты для выбранного диапазона. */
    /**
     * Переход в мониторинг сайта (демон `php cli serve:monitor`) для тех, у кого есть право admin.monitoring.permission.
     * Токен из config monitor.token кладётся в ссылку: демон запомнит его в cookie и уберёт из адреса.
     */
    public function monitoring(Request $request): mixed
    {
        $admin = $this->admin($request);

        abort_unless($admin->canMonitor(), 403);

        # Есть плагин «Производительность»: мониторинг живёт внутри админки, во внешний демон уходить не нужно.
        $plugin = PluginManager::find('performance');

        if ($plugin !== null) {
            return redirect($plugin->url());
        }

        $host = (string) config('monitor.http_host', '127.0.0.1');
        $host = in_array($host, ['', '0.0.0.0', '::'], true) ? '127.0.0.1' : $host;
        $token = (string) config('monitor.token', '');

        return redirect('http://' . $host . ':' . (int) config('monitor.http_port', 9501) . '/' . ($token !== '' ? '?token=' . rawurlencode($token) : ''));
    }

    /**
     * «Дашборд → Обновления»: версии того, на чём работает сайт (PHP, расширения, модули). Источника обновлений
     * (репозитория, куда можно сходить за новой версией) у проекта нет, поэтому страница честно показывает установленное,
     * а новые версии нужно смотреть в репозитории проекта.
     */
    public function updates(Request $request): mixed
    {
        $admin = $this->admin($request);

        $extensions = [];

        foreach (['swoole', 'openswoole', 'xhprof', 'tideways_xhprof', 'pdo_sqlite', 'pdo_mysql', 'pdo_pgsql', 'redis', 'opcache', 'mbstring', 'intl', 'gd', 'imagick'] as $name) {
            extension_loaded($name) && $extensions[$name] = (string) (phpversion($name) ?: '');
        }

        $modules = [];

        foreach (glob(base_path('modules') . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $modules[basename($dir)] = is_file($dir . '/README.MD') ? date('Y-m-d', (int) filemtime($dir . '/README.MD')) : '';
        }

        ksort($modules);

        return $this->page($admin, 'admin::Pages.Updates', [
            'title' => __('admin::ui.updates.title'),
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'os' => PHP_OS_FAMILY,
            'extensions' => $extensions,
            'modules' => $modules,
            'env' => (string) config('app.env', ''),
        ]);
    }

    public function widgets(Request $request): mixed
    {
        $admin = $this->admin($request);
        $class = $this->registry->dashboard() ?? abort(404);
        $dashboard = new $class();

        $this->renderTree($this->dashboardTree($dashboard, $request), $admin);

        return response()->json([
            'range' => $admin->range(),
            'widgets' => $admin->renderedWidgets(),
            'classes' => $admin->renderedWidgetClasses(),
            'switch' => $this->rangeSwitch($admin),
        ]);
    }

    # ================================================================ список

    public function index(Request $request, string $resource): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');

        # Ресурс без списка: сразу форма его единственной записи.
        if ($class::$single && ($single = $res->singleRecord()) !== null) {
            return redirect($admin->url($resource . '/' . $single->getKey() . '/edit'));
        }

        $trashed = $this->trashedMode($request, $class);
        $trashed && $this->maybePurge($class);

        $fields = $this->indexFields($res, $request);
        $columns = array_map(static fn (Field $f): array => $f->column(), $fields);

        $actions = [];
        foreach ($this->actionsFor($res, $trashed) as $action) {
            $actions[] = $action->toArray();
        }

        $state = [
            'url' => $admin->url($resource . '/data') . ($trashed ? '?trashed=1' : ''),
            'base' => $admin->url($resource),
            'actionUrl' => $admin->url($resource . '/actions'),
            'columns' => $columns,
            'rowKey' => $class::primaryColumn(),
            'perPage' => $class::perPage(),
            'actions' => $actions,
            'lang' => $admin->jsLang(),
            'trashed' => $trashed,
            'external' => $class::$openOnSite,
            'can' => [
                'create' => $admin->can('create', $class), 'update' => $admin->can('update', $class),
                'delete' => $admin->can('delete', $class), 'view' => $admin->can('view', $class),
            ],
        ];

        return $this->page($admin, 'admin::Pages.Index', [
            'resource' => $class,
            'slug' => $resource,
            'title' => $class::pluralLabel(),
            'trashed' => $trashed,
            'soft' => $class::softColumn() !== null,
            'trashCount' => $class::softColumn() !== null ? $class::query(true)->count() : 0,
            'toolbar' => $this->renderTree(Collector::collect(fn () => $res->toolbar()), $admin),
            'canCreate' => $state['can']['create'],
            'state' => json_encode($state, self::JSON),
        ]);
    }

    /** Данные таблицы: POST JSON протокола Wex DataTable. */
    public function data(Request $request, string $resource): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');

        $fields = $this->indexFields($res, $request);
        $trashed = $this->trashedMode($request, $class);

        try {
            $plan = $class::plan($fields);
            $body = $request->json() ?: $request->all();
            $body = is_array($body) ? $body : [];
            $collapse = $class::collapseBy();

            $result = $collapse === null
                ? $this->tables->run($plan, $body, $class::query($trashed), $admin->url($resource))
                : $this->collapsedPage($plan, $body, $class, $trashed, $admin->url($resource), $collapse);
        } catch (ResourceAPIException | InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        foreach ($fields as $field) {
            $field->preload($result['data'], $class::primaryColumn());
        }

        foreach ($result['data'] as $i => $row) {
            foreach ($fields as $field) {
                $value = $this->dig($row, $field->name);
                $row[$field->name] = $field->display($value, $row);

                # Превью -> оригинал: таблица показывает миниатюру, а по клику открывает полный размер (lightbox).
                if ($field instanceof \Modules\Admin\Fields\Image && is_string($row[$field->name]) && $row[$field->name] !== '') {
                    $row['_full'][$row[$field->name]] = $field->fullUrl($value, $row) ?? $row[$field->name];
                }
            }

            $result['data'][$i] = $row;
        }

        return response()->json($result);
    }

    /**
     * Список со свёрткой (Resource::collapseBy): забирает все подходящие строки порциями по 50, собирает группы
     * и делит уже группы на страницы, подставляя свои итоги в ответ.
     *
     * @param array<string, mixed> $body
     * @param array{column: string, separator?: string} $collapse
     * @return array<string, mixed>
     */
    private function collapsedPage(mixed $plan, array $body, string $class, bool $trashed, string $url, array $collapse): array
    {
        $page = max(1, (int) ($body['page'] ?? 1));
        $per = max(1, (int) ($body['per_page'] ?? $class::perPage()));
        $rows = [];
        $part = ['data' => []];

        for ($p = 1; $p <= 40; $p++) {
            $part = $this->tables->run($plan, [...$body, 'page' => $p, 'per_page' => 50], $class::query($trashed), $url);
            $rows = [...$rows, ...$part['data']];

            if ($p >= (int) ($part['paginator']['meta']['pages']['last_page'] ?? 1)) {
                break;
            }
        }

        $groups = [];
        $column = $collapse['column'];
        $separator = $collapse['separator'] ?? '.';

        foreach ($rows as $row) {
            $value = (string) $this->dig($row, $column);
            $at = $separator === '' ? false : strpos($value, $separator);
            $key = (string) ($at === false ? $value : substr($value, 0, $at));
            $tail = $at === false ? '' : substr($value, $at + strlen($separator));

            if (!isset($groups[$key])) {
                $groups[$key] = $row;
                $groups[$key][$column] = $key;
                $groups[$key]['_items'] = [];
                $groups[$key]['_count'] = 0;
            } elseif (isset($row['id'], $groups[$key]['id']) && $row['id'] < $groups[$key]['id']) {
                $groups[$key]['id'] = $row['id'];
            }

            $tail !== '' && $groups[$key]['_items'][] = $tail;
            $groups[$key]['_count']++;
        }

        $groups = array_values($groups);
        $total = count($groups);
        $last = max(1, (int) ceil($total / $per));
        $from = $total === 0 ? 0 : ($page - 1) * $per + 1;
        $slice = array_slice($groups, ($page - 1) * $per, $per);

        $part['data'] = $slice;
        $part['paginator']['meta']['pages'] = ['total' => $total, 'current_page' => $page, 'per_page' => $per, 'last_page' => $last];
        $part['paginator']['meta']['rows'] = ['from' => $from, 'to' => $from === 0 ? 0 : $from + count($slice) - 1];

        return $part;
    }

    # ================================================================ форма

    public function create(Request $request, string $resource): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'create');

        return $this->form($admin, $request, $class, $res, null, 'create');
    }

    public function edit(Request $request, string $resource, string $id): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');
        $record = $class::find($id, false) ?? abort(404);
        abort_unless($admin->can('update', $class, $record), 403);

        return $this->form($admin, $request, $class, $res, $record, 'edit');
    }

    public function store(Request $request, string $resource): mixed
    {
        return $this->save($request, $resource, null);
    }

    public function update(Request $request, string $resource, string $id): mixed
    {
        return $this->save($request, $resource, $id);
    }

    # ================================================================ просмотр

    public function show(Request $request, string $resource, string $id): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');
        $record = $class::find($id) ?? abort(404);
        abort_unless($admin->can('view', $class, $record), 403);

        if ($class::$single) {
            return redirect($admin->url($resource . '/' . $record->getKey() . '/edit'));
        }

        if ($class::$openOnSite && ($siteUrl = $res->siteUrl($record)) !== null) {
            return redirect($siteUrl);
        }

        $rr = new ResourceRequest($request, $record, 'show');
        $values = $res->values($record);
        $values = $this->withLoaded($values, $res->leaves($rr), $record);
        $rows = [];
        $docs = [];

        foreach ($res->leaves($rr) as $field) {
            if (!$field->onDetail || $field->isSecret()) {
                continue;
            }

            $value = str_contains($field->name, '.') ? $this->relationValue($record, $field->name) : ($values[$field->name] ?? null);

            if ($field instanceof Wysiwyg) {
                $docs[$field->name] = $field->toForm($value);
                $rows[] = ['label' => $field->label, 'kind' => 'doc', 'name' => $field->name, 'value' => null];
                continue;
            }

            if ($field instanceof File && $field->isMedia()) {
                $rows[] = [
                    'label' => $field->label, 'kind' => 'media', 'name' => $field->name, 'value' => null,
                    'items' => is_array($value) ? $value : [], 'image' => $field instanceof \Modules\Admin\Fields\Image,
                ];
                continue;
            }

            if ($field instanceof Repeater) {
                $rows[] = ['label' => $field->label, 'kind' => 'rows', 'name' => $field->name, 'value' => null] + $this->repeaterRows($field, $value);
                continue;
            }

            $shown = $field->display($value, $values);
            $kind = match (true) {
                $field instanceof File => ($field instanceof \Modules\Admin\Fields\Image ? 'image' : 'link'),
                $field->type === 'boolean' => 'boolean',
                $field instanceof \Modules\Admin\Fields\Color => 'color',
                default => 'text',
            };

            $rows[] = ['label' => $field->label, 'kind' => $kind, 'name' => $field->name, 'value' => is_scalar($shown) || $shown === null ? $shown : json_encode($shown, self::JSON)];
        }

        return $this->page($admin, 'admin::Pages.Show', [
            'resource' => $class, 'slug' => $resource, 'record' => $record, 'recordTitle' => $res->title($record),
            'title' => $res->title($record), 'rows' => $rows, 'trashed' => $record->trashed(),
            'canUpdate' => !$record->trashed() && $admin->can('update', $class, $record),
            'canDelete' => $admin->can('delete', $class, $record),
            'docs' => json_encode($docs + ['__lang' => ['gallery' => __('admin::ui.gallery')]], self::JSON), 'hasDocs' => $docs !== [],
        ]);
    }

    /**
     * Строки повторителя для просмотра: колонки по полям, ячейка знает свой вид (галочка, цвет, картинка, текст).
     *
     * @return array{columns: list<array{label: string, kind: string}>, items: list<list<array{kind: string, value: mixed}>>}
     */
    private function repeaterRows(Repeater $field, mixed $value): array
    {
        $kindOf = static fn (Field $c): string => match (true) {
            $c instanceof \Modules\Admin\Fields\Image => 'image',
            $c instanceof File => 'link',
            $c->type === 'boolean' => 'boolean',
            $c instanceof \Modules\Admin\Fields\Color => 'color',
            default => 'text',
        };

        $columns = array_map(static fn (Field $c): array => ['label' => $c->label, 'kind' => $kindOf($c)], $field->children());
        $source = is_string($value) ? json_decode($value, true) : $value;
        $items = [];

        foreach (is_array($source) ? array_values($source) : [] as $row) {
            $cells = [];

            foreach ($field->children() as $child) {
                $raw = is_array($row) ? ($row[$child->name] ?? null) : null;
                $shown = $child->display($raw, is_array($row) ? $row : []);
                $cells[] = ['kind' => $kindOf($child), 'value' => is_scalar($shown) || $shown === null ? $shown : json_encode($shown, self::JSON)];
            }

            $items[] = $cells;
        }

        return ['columns' => $columns, 'items' => $items];
    }

    # ================================================================ удаление

    public function confirmDelete(Request $request, string $resource, string $id): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');
        $record = $class::find($id) ?? abort(404);
        abort_unless($admin->can('delete', $class, $record), 403);

        return $this->page($admin, 'admin::Pages.Delete', [
            'resource' => $class, 'slug' => $resource, 'record' => $record, 'recordTitle' => $res->title($record),
            'title' => __('admin::ui.delete.title'), 'forever' => $record->trashed() || $class::softColumn() === null,
        ]);
    }

    public function destroy(Request $request, string $resource, string $id): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');
        $record = $class::find($id) ?? abort(404);
        abort_unless($admin->can('delete', $class, $record), 403);

        $forever = $this->remove($res, $class, $record);

        return redirect($admin->url($resource) . ($forever && $class::softColumn() !== null ? '?trashed=1' : ''))
            ->with('admin_flash', ['type' => 'success', 'text' => $forever ? __('admin::ui.delete.done_forever') : __('admin::ui.delete.done_trash')]);
    }

    # ================================================================ массовые действия

    public function action(Request $request, string $resource, string $action): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');
        $trashed = $this->trashedMode($request, $class);
        $found = null;

        foreach ($this->actionsFor($res, $trashed) as $candidate) {
            $candidate->name === $action && $found = $candidate;
        }

        $found !== null || abort(404);

        # Экспорт выбранных записей: страница не перезагружается, браузер получает адрес скачивания.
        if ($action === 'export') {
            $ids = array_slice(array_values(array_unique(array_map('strval', (array) ($request->json('ids') ?? $request->input('ids', []))))), 0, 1000);

            return response()->json([
                'message' => __('admin::ui.actions.export_started', ['count' => count($ids)]), 'count' => count($ids), 'reload' => false,
                'download' => $admin->url($resource . '/export') . '?ids=' . rawurlencode(implode(',', $ids)) . ($trashed ? '&trashed=1' : ''),
            ]);
        }

        $ids = array_slice(array_values(array_unique(array_map('strval', (array) ($request->json('ids') ?? $request->input('ids', []))))), 0, 200);
        $records = [];

        foreach ($ids as $id) {
            $record = $class::find($id);
            $record !== null && $admin->can($found->ability(), $class, $record) && $records[] = $record;
        }

        if ($records === []) {
            return response()->json(['message' => __('admin::ui.actions.none_available'), 'count' => 0], 422);
        }

        $count = 0;

        if ($action === 'delete') {
            foreach ($records as $record) {
                $this->remove($res, $class, $record);
                $count++;
            }
        } elseif ($action === 'restore') {
            foreach ($records as $record) {
                $record->restore() && $count++;
            }
        } else {
            ($found->handler() ?? abort(500))($records);
            $count = count($records);
        }

        return response()->json(['message' => __('admin::ui.actions.done', ['count' => $count]), 'count' => $count]);
    }

    # ================================================================ служебное

    /** Варианты для Smart Select: GET ?q=... */
    public function options(Request $request, string $resource, string $field): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');

        foreach ($res->leaves(new ResourceRequest($request, null, 'create')) as $candidate) {
            if ($candidate instanceof Select && $candidate->name === $field) {
                return response()->json(['data' => $candidate->search(trim((string) $request->query('q', '')))]);
            }
        }

        abort(404);
    }

    /** Экспорт в CSV: вся таблица (вкладка «Корзина» отдельно) или выбранные записи (?ids=1,2,3). */
    public function export(Request $request, string $resource): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');

        $trashed = $this->trashedMode($request, $class);
        $fields = CsvPorter::fields($res->leaves(new ResourceRequest($request, null, 'create')));
        $key = (new ($class::modelClass())())->getKeyName();
        $limit = max(1, (int) config('admin.csv.max_rows', 50000));

        $query = $class::query($trashed);
        $ids = array_values(array_filter(array_map('trim', explode(',', (string) $request->query('ids', ''))), static fn (string $v): bool => $v !== ''));
        $ids !== [] && $query->whereIn($key, array_slice($ids, 0, 1000));

        $records = [];

        foreach ($query->limit($limit)->get() as $record) {
            $admin->can('view', $class, $record) && $records[] = $record;
        }

        $csv = CsvPorter::export($key, $fields, $records, static fn (Model $r): array => $res->values($r));

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^a-z0-9_-]+/i', '-', $resource) . '-' . date('Ymd-His') . '.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Импорт из CSV (multipart, поле `csv`). Колонки сопоставляются с полями по имени (или подписи); если первая колонка
     * (ключ записи) есть и такая запись существует, она обновляется, иначе создаётся. Каждая строка проходит те же правила
     * проверки, что и форма. Колонок нет в файле: при обновлении поле не трогается.
     */
    public function import(Request $request, string $resource): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'create');
        $back = redirect($admin->url($resource));

        $file = $request->file('csv');

        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $back->with('admin_flash', ['type' => 'error', 'text' => __('admin::ui.import.no_file')]);
        }

        if (($file->getSize() ?: 0) > (int) config('admin.csv.max_bytes', 5 * 1024 * 1024)) {
            return $back->with('admin_flash', ['type' => 'error', 'text' => __('admin::ui.import.too_big')]);
        }

        $parsed = CsvPorter::parse((string) file_get_contents($file->path()), (int) config('admin.csv.max_import_rows', 5000));
        $key = (new ($class::modelClass())())->getKeyName();
        $fields = CsvPorter::fields($res->leaves(new ResourceRequest($request, null, 'create')));
        $fields = array_values(array_filter($fields, static fn (Field $f): bool => $f->onForm && !$f->readonly));

        $map = [];

        foreach ($parsed['header'] as $column) {
            foreach ($fields as $field) {
                if (mb_strtolower($column) === mb_strtolower($field->name) || mb_strtolower($column) === mb_strtolower((string) $field->label)) {
                    $map[$column] = $field;
                }
            }
        }

        if ($map === [] || $parsed['rows'] === []) {
            return $back->with('admin_flash', ['type' => 'error', 'text' => __('admin::ui.import.empty')]);
        }

        $created = $updated = $failed = 0;
        $errors = [];

        foreach ($parsed['rows'] as ['line' => $line, 'data' => $data]) {
            try {
                $result = $this->importRow($request, $admin, $class, $res, $map, $key, $data);
            } catch (\Throwable $e) {
                $result = ['error' => $e->getMessage()];
            }

            if (isset($result['error'])) {
                $failed++;
                count($errors) < 8 && $errors[] = __('admin::ui.import.row', ['line' => $line]) . ': ' . $result['error'];
            } elseif ($result['created']) {
                $created++;
            } else {
                $updated++;
            }
        }

        $text = __('admin::ui.import.done', ['created' => $created, 'updated' => $updated, 'failed' => $failed]);
        $errors !== [] && $text .= ' ' . implode('; ', $errors);

        return $back->with('admin_flash', ['type' => $failed === 0 ? 'success' : ($created + $updated > 0 ? 'info' : 'error'), 'text' => $text]);
    }

    /**
     * Одна строка CSV через тот же путь, что и форма: проверка правил, fromInput, колонки модели, поля со своим сохранением.
     *
     * @param array<string, Field> $map колонка файла => поле
     * @param array<string, string> $data
     * @return array{created: bool}|array{error: string}
     */
    private function importRow(Request $request, Admin $admin, string $class, Resource $res, array $map, string $key, array $data): array
    {
        $id = trim((string) ($data[$key] ?? ''));
        $record = $id === '' ? null : $class::find($id, false);
        $creating = $record === null;

        if (!$admin->can($creating ? 'create' : 'update', $class, ...($creating ? [] : [$record]))) {
            return ['error' => __('admin::ui.import.forbidden')];
        }

        $rr = new ResourceRequest($request, $record, $creating ? 'store' : 'update');
        $present = [];

        foreach ($map as $column => $field) {
            $present[$field->name] = CsvPorter::raw($field, (string) ($data[$column] ?? ''));
        }

        $fields = array_values(array_filter($res->leaves($rr), static fn (Field $f): bool => $f->onForm && !$f->readonly && ($creating || array_key_exists($f->name, $present))));

        $input = $rules = $labels = [];

        foreach ($fields as $field) {
            $input[$field->name] = array_key_exists($field->name, $present) ? $present[$field->name] : ($field instanceof \Modules\Admin\Fields\Boolean ? '0' : $field->default);
            $rules[$field->name] = $field->rulesFor($creating);
            $labels[$field->name] = $field->label;
        }

        $validator = Validator::make($input, $rules, [], $labels);

        if ($validator->fails()) {
            $messages = [];

            foreach ($validator->errors() as $list) {
                foreach ((array) $list as $message) {
                    $messages[] = (string) $message;
                }
            }

            return ['error' => implode(', ', array_slice($messages, 0, 3))];
        }

        $meta = $class::metadata();
        $model = $record ?? new ($class::modelClass())();
        $before = $record === null ? [] : $res->values($record);
        $assign = $later = [];

        foreach ($fields as $field) {
            $field->original = $before[$field->name] ?? null;
            $value = $field->fromInput($input[$field->name], $request);

            if ($field->hasSaver()) {
                $later[] = [$field, $value];
                continue;
            }

            if ($value === Field::SKIP) {
                continue;
            }

            if ($value === '' && ($meta->fieldByColumn($field->name)?->nullable ?? false)) {
                $value = null;
            }

            $assign[$field->name] = $value;
        }

        $assign = $res->filling($request, $creating ? null : $record, $assign);
        $model->forceFill($assign)->save();

        foreach ($later as [$field, $value]) {
            $field->persist($model, $value, $request);
        }

        $res->afterSave($request, $model, $creating, 'import');

        return ['created' => $creating];
    }

    # ================================================================ язык и уведомления

    public function locale(Request $request, string $code): mixed
    {
        $admin = $this->admin($request);

        isset($admin->locales()[$code]) && session(['admin_locale' => $code]);

        return redirect(back()->getTargetUrl() ?: $admin->url());
    }

    public function theme(Request $request, string $code): mixed
    {
        $admin = $this->admin($request);

        \Modules\Admin\Theme::remember($request, $code);

        return redirect(back()->getTargetUrl() ?: $admin->url());
    }

    public function notificationsRead(Request $request): mixed
    {
        $admin = $this->admin($request);
        Notifications::markAllRead($admin);

        return redirect(back()->getTargetUrl() ?: $admin->url());
    }

    # ================================================================ внутреннее

    private function admin(Request $request): Admin
    {
        return new Admin($request, $this->registry);
    }

    /** @return array{0: Admin, 1: class-string<Resource>, 2: Resource} */
    private function open(Request $request, string $slug, string $ability): array
    {
        $class = $this->registry->find($slug) ?? abort(404);
        $admin = $this->admin($request);

        abort_unless($admin->can($ability, $class), 403);

        return [$admin, $class, new $class()];
    }

    private function page(Admin $admin, string $view, array $data): string
    {
        return (string) view($view, $data + [
            'admin' => $admin,
            'menu' => $admin->menu(),
            'flash' => session('admin_flash'),
        ]);
    }

    /**
     * Переключатель периода (partials/range-switch, заменяется файлом UI/Partials/range-switch.blade.php).
     * Пустая строка, если у дашборда нет периодов. Состояние (какая кнопка активна) задаёт сервер, JS его только подменяет.
     */
    private function rangeSwitch(Admin $admin): string
    {
        $ranges = $admin->ranges();

        if ($ranges === []) {
            return '';
        }

        $items = [];

        foreach ($ranges as $key => $range) {
            $items[] = ['key' => (string) $key, 'label' => $range->label, 'active' => (string) $key === $admin->range()];
        }

        return (string) view($admin->view('Partials.RangeSwitch'), ['admin' => $admin, 'ranges' => $items, 'range' => $admin->range()]);
    }

    /** @param list<Renderable> $tree */
    private function renderTree(array $tree, Admin $admin): string
    {
        return implode('', array_map(static fn (Renderable $r): string => $r->render($admin), $tree));
    }

    /** @return list<Field> */
    private function indexFields(Resource $res, Request $request): array
    {
        return array_values(array_filter(
            $res->leaves(new ResourceRequest($request, null, 'index')),
            static fn (Field $f): bool => $f->onIndex && !$f->isSecret(),
        ));
    }

    private function trashedMode(Request $request, string $class): bool
    {
        return $class::softColumn() !== null && (string) $request->query('trashed', '') === '1';
    }

    /** @return list<Action> */
    private function actionsFor(Resource $res, bool $trashed): array
    {
        $builtin = $trashed
            ? [Action::make('restore', __('admin::ui.actions.restore'))->icon('fa-solid fa-rotate-left')->can('restore'),
               Action::make('delete', __('admin::ui.actions.delete_forever'))->icon('fa-solid fa-trash')->danger()->confirm(__('admin::ui.actions.confirm_forever'))->can('delete')]
            : [Action::make('delete', $res::softColumn() !== null ? __('admin::ui.actions.to_trash') : __('admin::ui.actions.delete'))->icon('fa-solid fa-trash')->danger()
                ->confirm($res::softColumn() !== null ? __('admin::ui.actions.confirm_trash') : __('admin::ui.actions.confirm_delete'))->can('delete')];

        $export = Action::make('export', __('admin::ui.actions.export'))->icon('fa-solid fa-file-csv')->can('view');

        return [...$builtin, $export, ...($trashed ? [] : $res->actions())];
    }

    /** Корзина чистится сама: иногда, при открытии списка удалённых (лотерея, как у сессий). */
    private function maybePurge(string $class): void
    {
        [$hit, $of] = array_pad(array_map('intval', (array) config('admin.purge_lottery', [2, 100])), 2, 100);

        if ($of > 0 && random_int(1, $of) <= $hit) {
            $class::purge((int) config('admin.trash_days', 7));
        }
    }

    /** @return bool true — запись стёрта навсегда */
    private function remove(Resource $res, string $class, Model $record): bool
    {
        $res->deleting($record);

        if ($class::softColumn() === null || $record->trashed()) {
            $values = $res->values($record);
            $record->forceDelete();
            $this->dropFiles($res, $values);

            return true;
        }

        $record->delete();

        return false;
    }

    /** Файлы стёртой записи удаляются с диска. */
    private function dropFiles(Resource $res, array $values): void
    {
        foreach ($res->leaves(new ResourceRequest(request(), null, 'show')) as $field) {
            if ($field instanceof File && !empty($values[$field->name])) {
                \Neo\Information\Persistence\Storage\Storage::disk((string) config('admin.disk', 'public'))->delete((string) $values[$field->name]);
            }
        }
    }

    private function dig(array $row, string $path): mixed
    {
        $value = $row;

        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    private function relationValue(Model $record, string $path): mixed
    {
        $segments = explode('.', $path);
        $column = array_pop($segments);
        $current = $record;

        foreach ($segments as $relation) {
            $current = $current?->getRelation($relation) ?? $current?->$relation;
        }

        return $current instanceof Model ? ($current->toArray()[$column] ?? $current->getAttribute($column)) : null;
    }

    /**
     * Значения полей, которые берутся не из колонки (Field::loadUsing(): связи через pivot и т.п.).
     *
     * @param array<string, mixed> $values
     * @param list<Field> $fields
     * @return array<string, mixed>
     */
    private function withLoaded(array $values, array $fields, Model $record): array
    {
        foreach ($fields as $field) {
            $field->hasLoader() && $values[$field->name] = $field->load($record);
        }

        return $values;
    }

    # ---------------------------------------------------------------- форма

    private function form(Admin $admin, Request $request, string $class, Resource $res, ?Model $record, string $mode): mixed
    {
        $rr = new ResourceRequest($request, $record, $mode);
        $tree = $this->prune($res->fields($rr));
        $leaves = $this->flatten($tree);
        $creating = $record === null;
        $values = $record === null ? [] : $this->withLoaded($res->values($record), $leaves, $record);
        $old = (array) session('admin_old', []);
        $errors = $this->groupErrors((array) session('admin_errors', []), $leaves);

        $slug = $class::slug();
        $form = $setters = $assets = $blanks = $selects = $files = [];
        $seq = 0;

        foreach ($leaves as $field) {
            $source = array_key_exists($field->name, $old) && !$field->isSecret() && !($field instanceof File)
                ? $old[$field->name]
                : ($values[$field->name] ?? null);
            $field instanceof Repeater && $field->original = $values[$field->name] ?? null;
            $form[$field->name] = $field->toForm($source);

            foreach ($field->assets() as $asset) {
                $assets[$asset] = true;
            }

            if ($field instanceof \Modules\Admin\Fields\Date) {
                $setters[] = $field->name;
            }

            if ($field instanceof Repeater) {
                $blanks[$field->name] = $field->blank();

                foreach ($field->children() as $child) {
                    $child->path = 'row.' . $child->name;
                    $child->inputName = $field->name . '[{{ i }}][' . $child->name . ']';
                    $child->errorPath = null;

                    if ($child instanceof File) {
                        $child->inRow = $field->name;
                        $childClient = $child->client($slug);
                        $childClient['tag'] = 'AdminDz' . ++$seq;
                        $childClient['row'] = true;
                        $files[$field->name . '.' . $child->name] = $childClient;
                    }
                }
            }

            $client = $field->client($slug);

            if ($client !== null && $client['kind'] === 'select') {
                $client['tag'] = 'AdminSel' . ++$seq;
                $client['source'] = is_array($client['source']) && isset($client['source']['remote'])
                    ? $admin->url($slug . '/options/' . $client['source']['remote']) . '?q={q}'
                    : $client['source'];
                $selects[$field->name] = $client;
                $field->view === 'admin::Fields.Select' && ($field->inputName = $field->name);
            } elseif ($client !== null && $client['kind'] === 'file') {
                $client['tag'] = 'AdminDz' . ++$seq;
                $files[$field->name] = $client;
            }

            $errors[$field->name] ??= [];
        }

        $assets = array_keys($assets);

        $tags = [];
        foreach ($selects as $name => $c) {
            $tags[$name] = $c['tag'];
        }
        foreach ($files as $name => $c) {
            $tags[$name] = $c['tag'];
        }

        $sets = [];
        # Панели Aside рисуются в боковой колонке, остальное в теле формы. Значения, правила и запись у них общие.
        $mainTree = array_values(array_filter($tree, static fn ($item): bool => !$item instanceof Aside));
        $asideTree = array_values(array_filter($tree, static fn ($item): bool => $item instanceof Aside));
        $body = $this->renderFields($mainTree, $tags, $sets, $errors);
        $side = $this->renderFields($asideTree, $tags, $sets, $errors) . (string) $res->sidebar($record, $creating ? 'create' : 'edit');

        $state = [
            'form' => $form, 'errors' => $errors, 'ui' => $sets === [] ? new \stdClass() : $sets,
            'blanks' => $blanks, 'setters' => $setters, 'selects' => $selects, 'files' => $files,
            'lang' => $admin->jsLang(),
        ];

        return $this->page($admin, 'admin::Pages.Form', [
            'resource' => $class, 'slug' => $slug, 'record' => $record, 'creating' => $creating,
            'title' => $creating ? __('admin::ui.form.creating_title', ['label' => $class::label()]) : __('admin::ui.form.editing_title', ['title' => $res->title($record)]),
            'action' => $creating ? $admin->url($slug) : $admin->url($slug . '/' . $record->getKey()),
            'cancel' => $class::$single ? $admin->url('dashboard') : ($creating ? $admin->url($slug) : $admin->url($slug . '/' . $record->getKey())),
            'body' => $body,
            'assets' => $assets,
            'state' => json_encode($state, self::JSON),
            'sidebar' => trim($side) === '' ? null : $side,
            'actionsInSidebar' => $res->actionsInSidebar(),
            'sidebarHide' => $res->sidebarHiddenOnTabs() === [] ? 'false' : implode(' || ', array_map(static fn (int $i): string => 'ui.tabs1 === ' . $i, $res->sidebarHiddenOnTabs())),
            'actions' => $res->formActions($record, $creating ? 'create' : 'edit'),
            'hasEditor' => in_array('wex-editor', $assets, true),
            'docFields' => json_encode(array_values(array_map(static fn (Field $f) => $f->name, array_filter($leaves, static fn (Field $f) => $f instanceof Wysiwyg))), self::JSON),
            'files' => $files,
        ]);
    }

    /** Убирает из дерева то, что не показывается в форме (и пустые группы). @return list<Field|Group> */
    private function prune(array $items): array
    {
        $out = [];

        foreach ($items as $item) {
            if ($item instanceof Group) {
                $children = $this->prune($item->children());
                $children !== [] && $out[] = $item->withChildren($children);
            } elseif ($item instanceof Field && $item->onForm) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /** @return list<Field> */
    private function flatten(array $items): array
    {
        $out = [];

        foreach ($items as $item) {
            $item instanceof Group ? array_push($out, ...$this->flatten($item->children())) : $out[] = $item;
        }

        return $out;
    }

    /** @param array<string, string> $tags */
    private function renderFields(array $items, array $tags, array &$sets, array $errors = []): string
    {
        $html = '';
        $tabs = [];

        $flush = function () use (&$tabs, &$html, $tags, &$sets, $errors): void {
            if ($tabs === []) {
                return;
            }

            $set = 'tabs' . (count($sets) + 1);
            $sets[$set] = 0;
            $list = [];
            $first = null;
            foreach ($tabs as $i => $tab) {
                # Ошибки на скрытой вкладке не видны: считаем их по вкладкам, открываем первую с ошибкой и метим заголовок.
                $bad = 0;
                foreach ($this->flatten($tab->children()) as $leaf) {
                    $bad += count($errors[$leaf->name] ?? []) > 0 ? 1 : 0;
                }

                if ($bad > 0 && $first === null) {
                    $first = $i;
                    $sets[$set] = $i;
                }

                $list[] = ['title' => $tab->title, 'icon' => $tab->icon, 'row' => $tab->row, 'index' => $i, 'errors' => $bad, 'content' => $this->renderFields($tab->children(), $tags, $sets, $errors)];
            }

            $html .= view('admin::Partials.Tabs', ['tabs' => $list, 'set' => $set]);
            $tabs = [];
        };

        foreach ($items as $item) {
            if ($item instanceof Tab) {
                $tabs[] = $item;
                continue;
            }

            $flush();

            if ($item instanceof Group) {
                $html .= view('admin::Partials.Panel', ['title' => $item->title, 'content' => $this->renderFields($item->children(), $tags, $sets, $errors)]);
            } else {
                $html .= $item->render(['tag' => $tags[$item->name] ?? null, 'tags' => $tags]);
            }
        }

        $flush();

        return $html;
    }

    /** Ошибки Validator -> по имени поля; ошибки строк повторителя («items.0.title») сливаются в «items». */
    private function groupErrors(array $raw, array $leaves): array
    {
        $names = array_map(static fn (Field $f): string => $f->name, $leaves);
        $out = [];

        foreach ($raw as $key => $messages) {
            $root = explode('.', (string) $key)[0];
            $target = in_array($key, $names, true) ? (string) $key : (in_array($root, $names, true) ? $root : (string) $key);
            $out[$target] = [...($out[$target] ?? []), ...array_map('strval', (array) $messages)];
        }

        return $out;
    }

    # ---------------------------------------------------------------- запись

    private function save(Request $request, string $slug, ?string $id): mixed
    {
        $class = $this->registry->find($slug) ?? abort(404);
        $admin = $this->admin($request);
        $res = new $class();
        $creating = $id === null;
        $record = $creating ? null : ($class::find($id, false) ?? abort(404));

        abort_unless($creating ? $admin->can('create', $class) : $admin->can('update', $class, $record), 403);

        $rr = new ResourceRequest($request, $record, $creating ? 'store' : 'update');
        $fields = array_values(array_filter($res->leaves($rr), static fn (Field $f): bool => $f->onForm && !$f->readonly));

        $data = $rules = $labels = [];
        foreach ($fields as $field) {
            $data[$field->name] = $field->raw($request);
            $rules[$field->name] = $field->rulesFor($creating);
            $labels[$field->name] = $field->label;
        }

        $validator = Validator::make($data, $rules, [], $labels);

        if ($validator->fails()) {
            $back = redirect($creating ? $admin->url($slug . '/create') : $admin->url($slug . '/' . $id . '/edit'));

            return $back->with('admin_errors', $validator->errors())
                ->with('admin_old', $this->flashable($request))
                ->with('admin_flash', ['type' => 'error', 'text' => __('admin::ui.form.check_fields')]);
        }

        $meta = $class::metadata();
        $model = $record ?? new ($class::modelClass())();
        $before = $record === null ? [] : $res->values($record);
        $assign = $later = [];

        foreach ($fields as $field) {
            $field->original = $before[$field->name] ?? null;
            $value = $field->fromInput($data[$field->name], $request);

            # Поле со своим сохранением (связи через pivot): пишется после самой модели, в её колонки не попадает.
            if ($field->hasSaver()) {
                $later[] = [$field, $value];
                continue;
            }

            if ($value === Field::SKIP) {
                continue;
            }

            if ($value === '' && ($meta->fieldByColumn($field->name)?->nullable ?? false)) {
                $value = null;
            }

            $assign[$field->name] = $value;
        }

        $assign = $res->filling($request, $creating ? null : $record, $assign);
        $model->forceFill($assign)->save();

        foreach ($later as [$field, $value]) {
            $field->persist($model, $value, $request);
        }

        # Запись прошла: поля убирают за собой то, что заменено (файлы на диске).
        foreach ($fields as $field) {
            array_key_exists($field->name, $assign) && !empty($before[$field->name]) && $field->cleanup($before[$field->name], $assign[$field->name]);
        }

        $custom = $res->afterSave($request, $model, $creating, (string) $request->input('_action', ''));

        if ($custom !== null) {
            return $custom;
        }

        return redirect($admin->url($slug . '/' . $model->getKey()))
            ->with('admin_flash', ['type' => 'success', 'text' => $creating ? __('admin::ui.form.created') : __('admin::ui.form.saved')]);
    }

    /** Введённое без паролей и служебных полей: уходит во flash-сессию для повторного показа формы. */
    private function flashable(Request $request): array
    {
        $input = $request->post();

        unset($input['_token'], $input['_method']);

        foreach ($input as $key => $_) {
            if (str_contains(strtolower((string) $key), 'password')) {
                unset($input[$key]);
            }
        }

        return $input;
    }
}
