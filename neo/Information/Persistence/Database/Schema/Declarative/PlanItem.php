<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Schema\Declarative;

/** Один будущий коммит: изменение вклада одного файла. */
final class PlanItem
{
    /**
     * @param 'apply'|'rollback'|'purge' $action
     * @param array{tables: array} $snapshot состояние вклада после коммита
     * @param list<Operation> $operations
     * @param array<string, array> $base состояние вклада до коммита (последний коммит файла)
     * @param list<Operation> $skipped разрушающие операции, пропущенные безопасным режимом
     */
    public function __construct(
        public readonly string $owner,
        public readonly string $name,
        public readonly string $action,
        public readonly string $hash,
        public readonly array $snapshot,
        public readonly array $operations,
        public readonly string $label,
        public readonly array $base = [],
        public readonly array $skipped = [],
    ) {}

    public function key(): string
    {
        return $this->owner . '::' . $this->name;
    }
}
