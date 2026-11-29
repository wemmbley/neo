<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Query;

use InvalidArgumentException;
use Neo\Information\Persistence\ORM\Builder;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\ResourceAPI\OrmResourceRepository;
use Neo\Network\ResourceAPI\ResourceQuery;

/**
 * Мост между Wex DataTable и ядром ResourceAPI. Принимает тело запроса таблицы
 * ({page, per_page, sort[], search, filters{match, items[]}}), переводит его в параметры ResourceQuery
 * и выполняет в процессе: без HTTP, токенов и лимитера API.
 *
 * Фильтры, сортировка по связям и поиск делает проверенное ядро; здесь только перевод операторов.
 */
final class DataTableQuery
{
    private const OPERATORS = [
        'equals' => '$eq', 'not_equals' => '$ne',
        'contains' => '$contains', 'not_contains' => '$notContains',
        'starts_with' => '$startsWith', 'ends_with' => '$endsWith',
        'greater_than' => '$gt', 'less_than' => '$lt',
        'greater_or_equal' => '$gte', 'less_or_equal' => '$lte',
        'between' => '$between', 'not_between' => '$notBetween',
        'in' => '$in', 'not_in' => '$notIn',
    ];

    /** Операторы с вариантом «с учётом регистра» ($eqc, $containsc ...). */
    private const CASE_AWARE = ['$eq', '$contains', '$notContains', '$startsWith', '$endsWith'];

    /**
     * @param array{resource: \Neo\Network\ResourceAPI\ResourceAPI, registry: \Neo\Network\ResourceAPI\ResourceRegistry, include: string} $plan
     * @param array<string, mixed> $body
     * @return array<string, mixed> {data: [...], paginator: {...}}
     */
    public function run(array $plan, array $body, Builder $builder, string $path): array
    {
        $params = $this->params($body);

        if ($plan['include'] !== '') {
            $params['include'] = $plan['include'];
        }

        $repository = new OrmResourceRepository($plan['registry']);
        $query = ResourceQuery::parse($plan['resource'], $params, $plan['registry']);
        $builder = $repository->query($plan['resource'], $query, $builder);

        if ($query->sorts === []) {
            $builder->orderBy($builder->getModel()->getTable() . '.' . $builder->getModel()::metadata()->primaryColumn, 'desc');
        }

        $paginator = $builder->paginate($query->perPage, $query->page, ['path' => $path]);

        return $paginator->through(fn (Model $model): array => $repository->present($plan['resource'], $model, $query))->toArray();
    }

    /** @return array<string, mixed> */
    public function params(array $body): array
    {
        $params = [];
        $conditions = [];

        foreach ((array) ($body['filters']['items'] ?? []) as $item) {
            if (is_array($item) && isset($item['field'], $item['operator'])) {
                $conditions[] = $this->condition($item);
            }
        }

        $group = $conditions === [] ? null : [(($body['filters']['match'] ?? 'all') === 'any' ? '$or' : '$and') => $conditions];

        $search = $body['search'] ?? null;
        if (is_array($search) && isset($search['value']) && $search['value'] !== '') {
            if (!empty($search['field'])) {
                $only = [(string) $search['field'] => ['$contains' => (string) $search['value']]];
                $group = $group === null ? ['$and' => [$only]] : ['$and' => [$group, $only]];
            } else {
                $params['search'] = (string) $search['value'];
            }
        }

        $group !== null && $params['filters'] = $group;

        $sorts = [];
        foreach ((array) ($body['sort'] ?? []) as $sort) {
            if (is_array($sort) && !empty($sort['field'])) {
                $sorts[] = $sort['field'] . ':' . (strtolower((string) ($sort['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc');
            }
        }
        $sorts !== [] && $params['sort'] = implode(',', $sorts);

        $params['page'] = ['number' => max(1, (int) ($body['page'] ?? 1)), 'size' => max(1, (int) ($body['per_page'] ?? 15))];

        return $params;
    }

    /** @return array<string, array<string, mixed>> */
    private function condition(array $item): array
    {
        $field = (string) $item['field'];
        $operator = (string) $item['operator'];
        $value = $item['value'] ?? null;

        switch ($operator) {
            case 'is_null':
                return [$field => ['$null' => true]];
            case 'is_not_null':
                return [$field => ['$null' => false]];
            case 'is_empty':
                return [$field => ['$eq' => '']];
            case 'is_not_empty':
                return [$field => ['$ne' => '']];
        }

        $op = self::OPERATORS[$operator] ?? throw new InvalidArgumentException("Неизвестный оператор «{$operator}».");

        if ($op === '$in' || $op === '$notIn') {
            $value = is_array($value) ? $value : array_map('trim', explode(',', (string) $value));
            $value = array_values(array_filter($value, static fn ($v) => $v !== ''));
        } elseif ($op === '$between' || $op === '$notBetween') {
            if (is_array($value) && !array_is_list($value)) {
                $value = [$value['from'] ?? $value['min'] ?? null, $value['to'] ?? $value['max'] ?? null];
            }

            if (!is_array($value) || count($value) !== 2) {
                throw new InvalidArgumentException("Оператор «{$operator}» ждёт два значения.");
            }
        }

        if (!empty($item['case_sensitive']) && in_array($op, self::CASE_AWARE, true)) {
            $op .= 'c';
        }

        return [$field => [$op => $value]];
    }
}
