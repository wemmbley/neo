<?php

declare(strict_types=1);

namespace Neo\Network\Http\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Runtime\Lifecycle;
use Neo\Foundation\Runtime\Swoole\SwooleApi;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Network\Http\HttpKernel;
use Neo\Network\Http\Server\SwooleServer;
use Neo\Security\Ddos\GateFactory;
use Neo\Security\Ddos\Store\SwooleTableStore;
use Throwable;

/**
 * Запускает асинхронный HTTP-сервер на Swoole (нужно расширение swoole или openswoole).
 *
 *   php cli serve:swoole
 *   php cli serve:swoole --workers=8 --mode=process
 *
 * Синхронный сервер без расширений: `php cli serve`.
 */
class ServeSwooleCommand extends Command
{
    protected string $signature = 'serve:swoole {--host=127.0.0.1 : Адрес} {--port=8000 : Порт} {--workers= : Число воркеров (по умолчанию SWOOLE_WORKERS, иначе число ядер CPU)} {--mode= : Режим Swoole: process или base (по умолчанию SWOOLE_MODE)}';

    protected string $description = 'Запускает асинхронный HTTP-сервер на Swoole';

    public function handle(): int
    {
        if (!extension_loaded('swoole') && !extension_loaded('openswoole')) {
            $this->error('Расширение swoole не установлено. Запустите `php cli serve`: движок работает и без него.');

            return self::FAILURE;
        }

        $host = (string) $this->option('host');
        $port = (int) $this->option('port');

        $options = [
            ...array_filter((array) config('runtime.swoole', []), static fn (mixed $value): bool => $value !== null),
            'host' => $host,
            'port' => $port,
        ];

        # Приоритет: опция --workers, затем SWOOLE_WORKERS (runtime.swoole.workers), затем число ядер CPU.
        $requested = $this->option('workers');

        if ($requested !== null && $requested !== '') {
            $options['workers'] = max(1, (int) $requested);
        } elseif (isset($options['workers'])) {
            $options['workers'] = max(1, (int) $options['workers']);
        } else {
            unset($options['workers']);
        }

        $mode = strtolower((string) $this->option('mode'));

        if ($mode !== '') {
            if (!in_array($mode, ['process', 'base'], true)) {
                $this->error("Режим «{$mode}» не поддерживается: допустимо process или base.");

                return self::FAILURE;
            }

            $options['mode'] = $mode;
        }

        $workers = $options['workers'] ?? SwooleApi::cpuNum();

        $this->fitDatabasePool($workers);

        $this->info("Swoole: http://{$host}:{$port} (workers: {$workers}, mode: " . ($options['mode'] ?? 'process') . ')');

        (new SwooleServer(kernel(HttpKernel::class), $options, kernel(Lifecycle::class), $this->ddosGate()))->start();

        return self::SUCCESS;
    }

    /**
     * Гейт защиты от DDoS (DDOS_EMERGENCY). Общая таблица счётчиков создаётся здесь, в master, до форка воркеров.
     * Сбой гейта не мешает запуску сервера.
     */
    private function ddosGate(): ?\Neo\Security\Ddos\Gate
    {
        try {
            $base = base_path();
            $probe = GateFactory::make($base, new \Neo\Security\Ddos\Store\MemoryStore(1));
            $settings = $probe->settings();
            $store = in_array($settings->store, ['auto', 'table'], true)
                ? SwooleTableStore::create($settings->tableSize)
                : GateFactory::store($settings, $probe->settings()->stateDir);

            $this->info('DDoS-гейт: DDOS_EMERGENCY=' . $settings->mode->value . ' (хранилище: ' . ($store instanceof SwooleTableStore ? 'Swoole\\Table' : $settings->store) . ')');

            return GateFactory::make($base, $store);
        } catch (Throwable $e) {
            $this->warn('DDoS-гейт выключен: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Пул соединений создаётся в каждом воркере: если `workers × pool.max` не помещается в
     * `max_connections` MySQL, уменьшаем пул до запуска воркеров и говорим об этом.
     */
    private function fitDatabasePool(int $workers): void
    {
        try {
            $reports = kernel(DatabaseManager::class)->fitPools($workers);
        } catch (Throwable) {
            return; # БД не настроена или недоступна: сервер всё равно стартует, ошибка появится при первом запросе
        }

        foreach ($reports as $name => $r) {
            $line = sprintf(
                'БД [%s]: пул %d на воркер × %d воркеров = %d из %d соединений MySQL (резерв %d).',
                $name, $r['applied'], $r['workers'], $r['applied'] * $r['workers'], $r['server_max'], $r['reserve'],
            );

            if ($r['applied'] < $r['configured']) {
                $this->warn($line . " DB_POOL_MAX={$r['configured']} не помещается: уменьшено до {$r['applied']}. "
                    . 'Поднимите max_connections в MySQL или уменьшите число воркеров.');
            } else {
                $this->info($line);
            }
        }
    }
}
