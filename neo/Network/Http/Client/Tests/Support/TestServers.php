<?php

declare(strict_types=1);

namespace Neo\Network\Http\Client\Tests\Support;

use Neo\Network\Http\Client\Factory;
use Neo\Network\Http\Client\PendingRequest;
use Neo\Network\Http\Client\Transport\CurlTransport;
use RuntimeException;

/**
 * Поднимает настоящие серверы для тестов транспорта и гасит их при выходе:
 *  - http(): `php -S` с router.php (обычное поведение сервера);
 *  - raw():  сырой TCP-сервер с заготовленными кривыми ответами.
 */
final class TestServers
{
    /** @var array<string, string> */
    private static array $urls = [];

    /** @var list<resource> */
    private static array $processes = [];

    public static function http(): string
    {
        return self::$urls['http'] ??= self::start(
            static fn (int $port): array => [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/router.php'],
            ['PHP_CLI_SERVER_WORKERS' => '4'],
        );
    }

    public static function raw(): string
    {
        return self::$urls['raw'] ??= self::start(
            static fn (int $port): array => [PHP_BINARY, __DIR__ . '/raw_server.php', (string) $port],
        );
    }

    /** Клиент на настоящем cURL-транспорте. Прокси из окружения отключён: тесты ходят только на localhost. */
    public static function client(array $defaults = []): PendingRequest
    {
        return (new Factory(new CurlTransport(), $defaults + ['timeout' => 10, 'connect_timeout' => 5]))->request()->withoutProxy();
    }

    /** Порт, на котором точно никто не слушает (для проверки «соединение отклонено»). */
    public static function closedPort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) parse_url('tcp://' . stream_socket_get_name($socket, false), PHP_URL_PORT);
        fclose($socket);

        return $port;
    }

    /** @param callable(int): list<string> $command */
    private static function start(callable $command, array $env = []): string
    {
        $port = self::closedPort();
        $descriptors = [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
        $process = proc_open($command($port), $descriptors, $pipes, null, $env + $_ENV + ['PATH' => (string) getenv('PATH')]);

        if (!is_resource($process)) {
            throw new RuntimeException('Не удалось запустить тестовый сервер.');
        }

        if (self::$processes === []) {
            register_shutdown_function(static function (): void {
                foreach (self::$processes as $p) {
                    proc_terminate($p);
                }
            });
        }

        self::$processes[] = $process;

        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);

            if ($connection !== false) {
                fclose($connection);

                return "http://127.0.0.1:{$port}";
            }

            usleep(50_000);
        }

        throw new RuntimeException("Тестовый сервер не ответил на порту {$port}.");
    }
}
