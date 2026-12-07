<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Analytics;

use SplFileObject;
use Throwable;

/**
 * Хранилище событий маркетинговой аналитики (трекер Compilers): дневные NDJSON-файлы.
 *
 * Почему файлы, а не БД: приём событий — самый горячий путь плагина (каждый посетитель сайта шлёт батчи),
 * а запись одной строки в конец файла стоит микросекунды, не требует соединения с БД и не создаёт блокировок
 * на таблице. Чтение (страница в админке) редкое и идёт потоком, построчно.
 *
 * Строка файла: один батч трекера с серверным конвертом:
 *   {"bid","site","vid","sid","uid","sent","sdk","env":{...},"ip","ua","recv":<мс>,"events":[...]}
 * Событие для вьюера собирается при чтении: событие + site/vid/sid/uid/env/ua из конверта.
 */
final class EventStore
{
    private static bool $dirReady = false;

    public function __construct(
        private readonly string $dir,
        private readonly int $retentionDays = 30,
        private readonly int $maxEvents = 100000,
    ) {}

    public static function fromConfig(): self
    {
        $plugin = new AnalyticsPlugin();

        return new self(
            (string) $plugin->settings('path', base_path('app/Storage/Analytics')),
            max(1, (int) $plugin->settings('retention_days', 30)),
            max(1000, (int) $plugin->settings('max_events', 100000)),
        );
    }

    /** @param array<string, mixed> $batch батч с конвертом (см. класс) */
    public function append(array $batch): void
    {
        if (!self::$dirReady) {
            is_dir($this->dir) || @mkdir($this->dir, 0775, true);
            self::$dirReady = true;
        }

        $line = json_encode($batch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($line === false) {
            return;
        }

        file_put_contents($this->file(gmdate('Y-m-d')), $line . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * События не раньше $fromMs (мс), по возрастанию времени, не больше max_events (берутся самые свежие).
     * Дубликаты батчей (доставка at-least-once) отбрасываются по bid.
     *
     * @return list<array<string, mixed>>
     */
    public function read(int $fromMs): array
    {
        $files = glob($this->dir . '/events-*.ndjson') ?: [];
        rsort($files);

        # Файл за день D содержит батчи, полученные в этот день; событие могло быть создано чуть раньше (офлайн-буфер),
        # поэтому берём ещё один день запаса.
        $minDay = gmdate('Y-m-d', max(0, intdiv($fromMs, 1000) - 86400));

        $seen = [];
        $chunks = [];
        $count = 0;

        foreach ($files as $path) {
            if (!preg_match('/events-(\d{4}-\d{2}-\d{2})\.ndjson$/', $path, $m) || $m[1] < $minDay) {
                continue;
            }

            $chunk = $this->readFile($path, $fromMs, $seen);
            $count += count($chunk);
            $chunks[] = $chunk;

            if ($count >= $this->maxEvents) {
                break;
            }
        }

        # Файлы шли от новых к старым: переворачиваем, чтобы вышло по возрастанию.
        $events = array_merge(...array_reverse($chunks ?: [[]]));
        usort($events, static fn (array $a, array $b): int => ($a['ts'] ?? 0) <=> ($b['ts'] ?? 0));

        return count($events) > $this->maxEvents ? array_slice($events, -$this->maxEvents) : $events;
    }

    /** Есть ли вообще данные (для подсказки «подключите трекер»). */
    public function hasData(): bool
    {
        return (glob($this->dir . '/events-*.ndjson') ?: []) !== [];
    }

    /** Удаляет файлы старше retention_days. Вызывается изредка (см. CollectController). */
    public function prune(): void
    {
        $limit = gmdate('Y-m-d', time() - $this->retentionDays * 86400);

        foreach (glob($this->dir . '/events-*.ndjson') ?: [] as $path) {
            if (preg_match('/events-(\d{4}-\d{2}-\d{2})\.ndjson$/', $path, $m) && $m[1] < $limit) {
                @unlink($path);
            }
        }
    }

    private function file(string $day): string
    {
        return $this->dir . '/events-' . $day . '.ndjson';
    }

    /**
     * @param array<string, true> $seen
     * @return list<array<string, mixed>>
     */
    private function readFile(string $path, int $fromMs, array &$seen): array
    {
        $out = [];

        try {
            $file = new SplFileObject($path, 'r');
        } catch (Throwable) {
            return [];
        }

        while (!$file->eof()) {
            $line = $file->fgets();

            if ($line === false || trim($line) === '') {
                continue;
            }

            $batch = json_decode($line, true);

            if (!is_array($batch) || !is_array($batch['events'] ?? null)) {
                continue;
            }

            $bid = (string) ($batch['bid'] ?? '');

            if ($bid !== '') {
                if (isset($seen[$bid])) {
                    continue;
                }

                $seen[$bid] = true;
            }

            $envelope = [
                'site' => $batch['site'] ?? null, 'vid' => $batch['vid'] ?? null, 'sid' => $batch['sid'] ?? null,
                'uid' => $batch['uid'] ?? null, 'env' => $batch['env'] ?? null, 'ua' => $batch['ua'] ?? null,
            ];

            foreach ($batch['events'] as $event) {
                if (is_array($event) && (int) ($event['ts'] ?? 0) >= $fromMs) {
                    $out[] = $event + $envelope;
                }
            }
        }

        return $out;
    }
}
