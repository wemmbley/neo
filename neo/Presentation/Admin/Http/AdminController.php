<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Http;

use InvalidArgumentException;
use Neo\Information\Persistence\ORM\Model;
use Neo\Information\Validator\Validator;
use Neo\Network\Http\Request;
use Neo\Network\ResourceAPI\Exceptions\ResourceAPIException;
use Neo\Presentation\Admin\Action;
use Neo\Presentation\Admin\Admin;
use Neo\Presentation\Admin\Fields\Field;
use Neo\Presentation\Admin\Fields\File;
use Neo\Presentation\Admin\Fields\Group;
use Neo\Presentation\Admin\Fields\Repeater;
use Neo\Presentation\Admin\Fields\Select;
use Neo\Presentation\Admin\Fields\Tab;
use Neo\Presentation\Admin\Fields\Wysiwyg;
use Neo\Presentation\Admin\Query\DataTableQuery;
use Neo\Presentation\Admin\Registry;
use Neo\Presentation\Admin\Resource;
use Neo\Presentation\Admin\ResourceRequest;
use Neo\Presentation\Admin\Widgets\Collector;
use Neo\Presentation\Admin\Widgets\Renderable;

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

        return $this->page($admin, 'admin::pages.dashboard', [
            'title' => $class::$title,
            'widgets' => $this->renderTree(Collector::collect(fn () => $dashboard->widgets()), $admin),
            'ranges' => $dashboard->ranges(),
            'range' => $admin->range(),
            'state' => json_encode(['url' => $admin->url('dashboard/widgets')], self::JSON),
        ]);
    }

    /** Только данные: перерисованные виджеты для выбранного диапазона. */
    public function widgets(Request $request): mixed
    {
        $admin = $this->admin($request);
        $class = $this->registry->dashboard() ?? abort(404);
        $dashboard = new $class();

        $this->renderTree(Collector::collect(fn () => $dashboard->widgets()), $admin);

        return response()->json(['range' => $admin->range(), 'widgets' => $admin->renderedWidgets()]);
    }

    # ================================================================ список

    public function index(Request $request, string $resource): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');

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
            'trashed' => $trashed,
            'can' => [
                'create' => $admin->can('create', $class), 'update' => $admin->can('update', $class),
                'delete' => $admin->can('delete', $class), 'view' => $admin->can('view', $class),
            ],
        ];

        return $this->page($admin, 'admin::pages.index', [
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
            $result = $this->tables->run($plan, is_array($body) ? $body : [], $class::query($trashed), $admin->url($resource));
        } catch (ResourceAPIException | InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        foreach ($result['data'] as $i => $row) {
            foreach ($fields as $field) {
                $value = $this->dig($row, $field->name);
                $row[$field->name] = $field->display($value, $row);
            }

            $result['data'][$i] = $row;
        }

        return response()->json($result);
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

        $rr = new ResourceRequest($request, $record, 'show');
        $values = $res->values($record);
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

            $shown = $field->display($value, $values);
            $kind = match (true) {
                $field instanceof File => ($field instanceof \Neo\Presentation\Admin\Fields\Image ? 'image' : 'link'),
                $field->type === 'boolean' => 'boolean',
                $field instanceof \Neo\Presentation\Admin\Fields\Color => 'color',
                default => 'text',
            };

            $rows[] = ['label' => $field->label, 'kind' => $kind, 'name' => $field->name, 'value' => is_scalar($shown) || $shown === null ? $shown : json_encode($shown, self::JSON)];
        }

        return $this->page($admin, 'admin::pages.show', [
            'resource' => $class, 'slug' => $resource, 'record' => $record, 'recordTitle' => $res->title($record),
            'title' => $res->title($record), 'rows' => $rows, 'trashed' => $record->trashed(),
            'canUpdate' => !$record->trashed() && $admin->can('update', $class, $record),
            'canDelete' => $admin->can('delete', $class, $record),
            'docs' => json_encode($docs, self::JSON), 'hasDocs' => $docs !== [],
        ]);
    }

    # ================================================================ удаление

    public function confirmDelete(Request $request, string $resource, string $id): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');
        $record = $class::find($id) ?? abort(404);
        abort_unless($admin->can('delete', $class, $record), 403);

        return $this->page($admin, 'admin::pages.delete', [
            'resource' => $class, 'slug' => $resource, 'record' => $record, 'recordTitle' => $res->title($record),
            'title' => 'Удаление', 'forever' => $record->trashed() || $class::softColumn() === null,
        ]);
    }

    public function destroy(Request $request, string $resource, string $id): mixed
    {
        [$admin, $class, $res] = $this->open($request, $resource, 'viewAny');
        $record = $class::find($id) ?? abort(404);
        abort_unless($admin->can('delete', $class, $record), 403);

        $forever = $this->remove($res, $class, $record);

        return redirect($admin->url($resource) . ($forever && $class::softColumn() !== null ? '?trashed=1' : ''))
            ->with('admin_flash', ['type' => 'success', 'text' => $forever ? 'Запись удалена навсегда.' : 'Запись перемещена в корзину.']);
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

        $ids = array_slice(array_values(array_unique(array_map('strval', (array) ($request->json('ids') ?? $request->input('ids', []))))), 0, 200);
        $records = [];

        foreach ($ids as $id) {
            $record = $class::find($id);
            $record !== null && $admin->can($found->ability(), $class, $record) && $records[] = $record;
        }

        if ($records === []) {
            return response()->json(['message' => 'Нет записей, доступных для этого действия.', 'count' => 0], 422);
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

        return response()->json(['message' => "Готово: {$count}.", 'count' => $count]);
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

    public function export(Request $request, string $resource): mixed
    {
        [$admin] = $this->open($request, $resource, 'viewAny');

        return redirect($admin->url($resource))->with('admin_flash', ['type' => 'info', 'text' => 'Экспорт в CSV пока не реализован.']);
    }

    public function import(Request $request, string $resource): mixed
    {
        [$admin] = $this->open($request, $resource, 'create');

        return redirect($admin->url($resource))->with('admin_flash', ['type' => 'info', 'text' => 'Импорт из CSV пока не реализован.']);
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
            ? [Action::make('restore', 'Восстановить')->icon('fa-solid fa-rotate-left')->can('restore'),
               Action::make('delete', 'Удалить навсегда')->icon('fa-solid fa-trash')->danger()->confirm('Стереть выбранные записи навсегда?')->can('delete')]
            : [Action::make('delete', $res::softColumn() !== null ? 'В корзину' : 'Удалить')->icon('fa-solid fa-trash')->danger()
                ->confirm($res::softColumn() !== null ? 'Переместить выбранные записи в корзину?' : 'Удалить выбранные записи навсегда?')->can('delete')];

        return [...$builtin, ...($trashed ? [] : $res->actions())];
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

    # ---------------------------------------------------------------- форма

    private function form(Admin $admin, Request $request, string $class, Resource $res, ?Model $record, string $mode): mixed
    {
        $rr = new ResourceRequest($request, $record, $mode);
        $tree = $this->prune($res->fields($rr));
        $leaves = $this->flatten($tree);
        $creating = $record === null;
        $values = $record === null ? [] : $res->values($record);
        $old = (array) session('admin_old', []);
        $errors = $this->groupErrors((array) session('admin_errors', []), $leaves);

        $slug = $class::slug();
        $form = $setters = $assets = $blanks = $selects = $files = [];
        $seq = 0;

        foreach ($leaves as $field) {
            $source = array_key_exists($field->name, $old) && !$field->isSecret() && !($field instanceof File)
                ? $old[$field->name]
                : ($values[$field->name] ?? null);
            $form[$field->name] = $field->toForm($source);

            foreach ($field->assets() as $asset) {
                $assets[$asset] = true;
            }

            if ($field instanceof \Neo\Presentation\Admin\Fields\Date) {
                $setters[] = $field->name;
            }

            if ($field instanceof Repeater) {
                $blanks[$field->name] = $field->blank();

                foreach ($field->children() as $child) {
                    $child->path = 'row.' . $child->name;
                    $child->inputName = $field->name . '[{{ i }}][' . $child->name . ']';
                    $child->errorPath = null;
                }
            }

            $client = $field->client($slug);

            if ($client !== null && $client['kind'] === 'select') {
                $client['tag'] = 'AdminSel' . ++$seq;
                $client['source'] = is_array($client['source']) && isset($client['source']['remote'])
                    ? $admin->url($slug . '/options/' . $client['source']['remote']) . '?q={q}'
                    : $client['source'];
                $selects[$field->name] = $client;
                $field->view === 'admin::fields.select' && ($field->inputName = $field->name);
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
        $body = $this->renderFields($tree, $tags, $sets);

        $state = [
            'form' => $form, 'errors' => $errors, 'ui' => $sets === [] ? new \stdClass() : $sets,
            'blanks' => $blanks, 'setters' => $setters, 'selects' => $selects, 'files' => $files,
        ];

        return $this->page($admin, 'admin::pages.form', [
            'resource' => $class, 'slug' => $slug, 'record' => $record, 'creating' => $creating,
            'title' => $creating ? 'Создание: ' . $class::label() : 'Редактирование: ' . $res->title($record),
            'action' => $creating ? $admin->url($slug) : $admin->url($slug . '/' . $record->getKey()),
            'cancel' => $creating ? $admin->url($slug) : $admin->url($slug . '/' . $record->getKey()),
            'body' => $body,
            'assets' => $assets,
            'state' => json_encode($state, self::JSON),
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
                $children !== [] && $out[] = $item::make($item->title, $children);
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
    private function renderFields(array $items, array $tags, array &$sets): string
    {
        $html = '';
        $tabs = [];

        $flush = function () use (&$tabs, &$html, $tags, &$sets): void {
            if ($tabs === []) {
                return;
            }

            $set = 'tabs' . (count($sets) + 1);
            $sets[$set] = 0;
            $list = [];
            foreach ($tabs as $i => $tab) {
                $list[] = ['title' => $tab->title, 'index' => $i, 'content' => $this->renderFields($tab->children(), $tags, $sets)];
            }

            $html .= view('admin::partials.tabs', ['tabs' => $list, 'set' => $set]);
            $tabs = [];
        };

        foreach ($items as $item) {
            if ($item instanceof Tab) {
                $tabs[] = $item;
                continue;
            }

            $flush();

            if ($item instanceof Group) {
                $html .= view('admin::partials.panel', ['title' => $item->title, 'content' => $this->renderFields($item->children(), $tags, $sets)]);
            } else {
                $html .= $item->render(['tag' => $tags[$item->name] ?? null]);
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
                ->with('admin_flash', ['type' => 'error', 'text' => 'Проверьте поля формы.']);
        }

        $meta = $class::metadata();
        $model = $record ?? new ($class::modelClass())();
        $before = $record === null ? [] : $res->values($record);
        $assign = [];

        foreach ($fields as $field) {
            $value = $field->fromInput($data[$field->name], $request);

            if ($value === Field::SKIP) {
                continue;
            }

            if ($value === '' && ($meta->fieldByColumn($field->name)?->nullable ?? false)) {
                $value = null;
            }

            $assign[$field->name] = $value;
        }

        $model->forceFill($assign)->save();

        foreach ($fields as $field) {
            if ($field instanceof File && array_key_exists($field->name, $assign) && !empty($before[$field->name]) && $before[$field->name] !== $assign[$field->name]) {
                \Neo\Information\Persistence\Storage\Storage::disk((string) config('admin.disk', 'public'))->delete((string) $before[$field->name]);
            }
        }

        return redirect($admin->url($slug . '/' . $model->getKey()))
            ->with('admin_flash', ['type' => 'success', 'text' => $creating ? 'Запись создана.' : 'Изменения сохранены.']);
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
