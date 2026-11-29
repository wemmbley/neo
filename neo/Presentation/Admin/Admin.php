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
     * Меню: дашборд и ресурсы по группам (только доступные пользователю).
     * Заодно проверяет поля всех ресурсов: ошибка в объявлении поля (например, несуществующая связь) падает сразу.
     *
     * @return list<array{title: ?string, items: list<array<string, mixed>>}>
     */
    public function menu(): array
    {
        $path = '/' . trim($this->request->path(), '/');
        $groups = [];

        if ($this->registry->dashboard() !== null) {
            $groups[''] = ['title' => null, 'items' => [[
                'label' => 'Дашборд', 'url' => $this->url('dashboard'), 'icon' => 'fa-solid fa-gauge',
                'active' => $path === $this->url('dashboard'),
            ]]];
        }

        foreach ($this->registry->resources() as $slug => $class) {
            (new $class())->leaves(new ResourceRequest($this->request));

            if (!$this->can('viewAny', $class)) {
                continue;
            }

            $key = (string) $class::$group;
            $groups[$key] ??= ['title' => $key === '' ? null : $key, 'items' => []];
            $groups[$key]['items'][] = [
                'label' => $class::pluralLabel(), 'url' => $this->url($slug), 'icon' => $class::$icon,
                'active' => $path === $this->url($slug) || str_starts_with($path, $this->url($slug) . '/'),
            ];
        }

        return array_values($groups);
    }

    # ---------------------------------------------------------------- диапазон дашборда

    public function range(): string
    {
        if ($this->range !== null) {
            return $this->range;
        }

        $dashboard = $this->registry->dashboard();
        $instance = $dashboard === null ? null : new $dashboard();
        $keys = $instance === null ? [] : array_keys($instance->ranges());
        $asked = (string) $this->request->query('range', '');

        return $this->range = in_array($asked, $keys, true) ? $asked : ($instance?->defaultRange() ?? '7d');
    }

    /** Подпись текущего диапазона («7 дней»). */
    public function rangeLabel(): string
    {
        $dashboard = $this->registry->dashboard();
        $labels = $dashboard === null ? [] : (new $dashboard())->ranges();

        return (string) ($labels[$this->range()] ?? $this->range());
    }

    /** Начало периода: Y-m-d H:i:s. */
    public function from(): string
    {
        $range = $this->range();

        return match (true) {
            $range === 'today' => date('Y-m-d 00:00:00'),
            $range === 'yesterday' => date('Y-m-d 00:00:00', strtotime('-1 day')),
            (bool) preg_match('/^(\d+)d$/', $range, $m) => date('Y-m-d H:i:s', strtotime('-' . (int) $m[1] . ' days')),
            default => date('Y-m-d 00:00:00'),
        };
    }

    /** Конец периода: Y-m-d H:i:s. */
    public function to(): string
    {
        return $this->range() === 'yesterday' ? date('Y-m-d 00:00:00') : date('Y-m-d H:i:s');
    }

    # ---------------------------------------------------------------- виджеты

    public function nextWidgetId(): string
    {
        return 'w' . (++$this->widgetSeq);
    }

    public function rememberWidget(string $id, string $html): void
    {
        $this->widgetBag[$id] = $html;
    }

    /** @return array<string, string> */
    public function renderedWidgets(): array
    {
        return $this->widgetBag;
    }
}
