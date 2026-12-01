<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Console\Concerns;

use Closure;
use Neo\Information\Persistence\Database\Exceptions\DatabaseException;
use Neo\Information\Persistence\Database\Schema\Declarative\Operation;
use Neo\Information\Persistence\Database\Schema\Declarative\SchemaMigrator;
use Neo\Information\Persistence\Database\Schema\Declarative\SchemaPlan;
use Throwable;

/**
 * Общее для команд, работающих с планом декларативных миграций: вывод плана,
 * вопросы пользователю и подтверждение разрушающих операций.
 */
trait HandlesSchemaPlans
{
    protected function interactive(): bool
    {
        return defined('STDIN') && stream_isatty(STDIN);
    }

    protected function ask(string $question): bool
    {
        fwrite(STDOUT, $question . ' [y/N] ');
        $answer = fgets(STDIN);

        return in_array(mb_strtolower(trim((string) $answer)), ['y', 'yes', 'д', 'да'], true);
    }

    /**
     * Выбор режима для плана с разрушающими операциями.
     *
     * @return 'all'|'safe'|'cancel'
     */
    protected function chooseMode(array $destructive, int $orphanCount = 0): string
    {
        $this->newLine();
        $this->warn(' В плане есть операции, которые удаляют или переименовывают данные и структуру: ');
        foreach ($destructive as $op) {
            /** @var Operation $op */
            $this->warn('   ' . $op->describe());
        }
        $this->newLine();
        $this->line('  [y] применить всё, включая удаления (данные удалённых колонок и таблиц будут потеряны)');
        $this->line('  [s] безопасно: применить остальное, без удалений и переименований (они останутся в БД и будут предложены снова)');
        $this->line('  [N] отмена');
        fwrite(STDOUT, 'Выбор [y/s/N]: ');

        return match (mb_strtolower(trim((string) fgets(STDIN)))) {
            'y', 'yes', 'д', 'да' => 'all',
            's', 'safe', 'б', 'безопасно' => 'safe',
            default => 'cancel',
        };
    }

    /** Вопрос о переименовании колонки; null вне терминала (тогда неоднозначность отклоняется). */
    protected function renameResolver(): ?Closure
    {
        return $this->interactive()
            ? fn (string $table, string $old, string $new): bool => $this->ask("Таблица {$table}: колонка «{$old}» исчезла, «{$new}» появилась. Это переименование (данные сохранятся)?")
            : null;
    }

    protected function printPlan(SchemaPlan $plan): void
    {
        foreach ($plan->warnings as $warning) {
            $this->warn(' ! ' . $warning);
        }

        foreach ($plan->items as $item) {
            $this->line("{$item->key()}  [{$item->label}]");

            if ($item->operations === []) {
                $this->comment('    структура не меняется');
            }

            foreach ($item->operations as $op) {
                $text = '    ' . $op->describe();
                $op->isDestructive() ? $this->warn($text) : $this->line($text);
            }

            foreach ($item->skipped as $op) {
                $this->comment('    пропущено (безопасный режим): ' . $op->describe());
            }
        }
    }

    /** Показывает SQL, ничего не выполняя. */
    protected function printPretend(SchemaMigrator $migrator, SchemaPlan $plan): void
    {
        $this->newLine();
        $this->comment('SQL (--pretend, ничего не выполнено):');

        foreach ($migrator->pretend($plan) as $line) {
            $this->line($line);
        }
    }

    /**
     * Применяет план с подтверждением разрушающих операций.
     *
     * @return int код выхода
     */
    protected function applyPlan(SchemaMigrator $migrator, SchemaPlan $plan, bool $yes): int
    {
        $confirm = $this->interactive()
            ? function (array $destructive): bool {
                $this->newLine();
                $this->warn(' ВНИМАНИЕ: операции ниже необратимо затрагивают данные или структуру ');
                foreach ($destructive as $op) {
                    /** @var Operation $op */
                    $this->warn('   ' . $op->describe());
                }

                return $this->ask('Продолжить?');
            }
            : null;

        try {
            $ok = $migrator->execute($plan, $yes, $confirm, fn (string $line) => $this->info('Commit ' . $line));
        } catch (Throwable $e) {
            return $this->fail($e);
        }

        if (!$ok) {
            $this->comment('Отменено, ничего не изменено.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    protected function fail(Throwable $e): int
    {
        $this->error($e instanceof DatabaseException || $e instanceof \LogicException ? $e->getMessage() : $e::class . ': ' . $e->getMessage());

        return self::FAILURE;
    }
}
