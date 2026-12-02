<?php

declare(strict_types=1);

namespace Neo\Network\Broker\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Network\Broker\BrokerManager;
use Throwable;

/** Состояние работающего брокера: `php cli broker:stats`. */
class BrokerStatsCommand extends Command
{
    protected string $signature = 'broker:stats';

    protected string $description = 'Показывает очереди, подписки и счётчики работающего брокера';

    public function __construct(private readonly BrokerManager $broker)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $stats = $this->broker->stats();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $server = (array) $stats['server'];
        $this->info('Брокер работает ' . $server['uptime'] . ' с · хранилище ' . $server['storage']);
        $this->line(sprintf(
            'клиентов %d · ждут сообщений %d · воркеров %d · принято %d · выдано %d · подтверждено %d · разослано %d · память %.1f МБ',
            $server['clients'], $server['waiters'], $server['workers'], $server['pushed'], $server['delivered'],
            $server['acked'], $server['published'], $server['memory'] / 1048576,
        ));

        $rows = [];

        foreach ((array) $stats['queues'] as $name => $q) {
            $rows[] = [(string) $name, (string) $q['ready'], (string) $q['delayed'], (string) $q['reserved']];
        }

        $rows === [] ? $this->line('Очереди пусты.') : $this->table(['Очередь', 'Готово', 'Отложено', 'В работе'], $rows);

        foreach ((array) $stats['topics'] as $topic => $subscribers) {
            $this->line("тема {$topic}: подписчиков {$subscribers}");
        }

        return self::SUCCESS;
    }
}
