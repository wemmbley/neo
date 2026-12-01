<?php

declare(strict_types=1);

namespace Neo\Information\Search\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Information\Search\Contracts\Searchable;
use Neo\Information\Search\Managers\SearchManager;

/**
 * Пересобирает индекс из его источника (`source` в настройках индекса: класс модели с интерфейсом Searchable).
 */
class SearchReindexCommand extends Command
{
    private const int PAGE = 200;

    protected string $signature = 'search:reindex {index? : Имя индекса (по умолчанию все индексы с source)} {--F|flush : Очистить индекс перед заполнением}';

    protected string $description = 'Пересобирает поисковый индекс из моделей';

    public function handle(): int
    {
        /** @var SearchManager $search */
        $search = kernel(SearchManager::class);

        $names = $this->argument('index') !== null ? [(string) $this->argument('index')] : $search->indexes();
        $done = 0;

        foreach ($names as $name) {
            $settings = $search->settings($name);

            if ($settings->source === null) {
                $this->warn("Индекс [{$name}]: не задан source, пропускаю.");

                continue;
            }

            if (!is_subclass_of($settings->source, Searchable::class)) {
                $this->error("Индекс [{$name}]: {$settings->source} должен реализовывать " . Searchable::class . '.');

                return self::FAILURE;
            }

            if ($this->option('flush')) {
                $search->flush($name);
            }

            $count = $this->reindex($search, $name, $settings->source);
            $this->info("Индекс [{$name}]: записей переиндексировано: {$count}.");
            $done++;
        }

        if ($done === 0) {
            $this->warn('Нечего переиндексировать: ни у одного индекса нет source.');
        }

        return self::SUCCESS;
    }

    /**
     * @param class-string<Searchable> $model
     */
    private function reindex(SearchManager $search, string $index, string $model): int
    {
        $count = 0;
        $offset = 0;

        do {
            $records = $model::query()->orderBy((new $model())->getKeyName())->limit(self::PAGE)->offset($offset)->get();

            foreach ($records as $record) {
                $search->replace($index, $record->searchKey(), $record->searchDocuments());
                $count++;
            }

            $offset += self::PAGE;
        } while (count($records) === self::PAGE);

        return $count;
    }
}
