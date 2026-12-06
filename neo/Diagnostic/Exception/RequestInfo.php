<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Exception;

use Neo\Network\Http\Contracts\RequestContextContract;
use Neo\Network\Http\Request;
use Throwable;

/**
 * Сведения о запросе и окружении для вкладки «Запрос» страницы исключения.
 * Секреты (пароли, токены, куки, авторизация) заменяются маской: страница не должна их светить.
 */
final class RequestInfo
{
    private const string MASK = '••••••';

    private const string SECRET = '/pass|pwd|token|secret|api[_-]?key|auth|cookie|session|card|cvv|csrf|xsrf|signature/i';

    /** @return array<string, mixed>|null */
    public static function capture(): ?array
    {
        try {
            $request = kernel(RequestContextContract::class)->request();

            return $request instanceof Request ? self::from($request) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    public static function from(Request $request): array
    {
        $route = $request->route();
        $headers = [];

        foreach ($request->headers()->toArray() as $name => $value) {
            $headers[(string) $name] = self::mask((string) $name, $value);
        }

        return [
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'path' => '/' . ltrim($request->path(), '/'),
            'ip' => (string) $request->ip(),
            'agent' => (string) $request->userAgent(),
            'route' => $route === null ? null : [
                'name' => $route->getName(),
                'uri' => '/' . ltrim($route->uri(), '/'),
                'action' => $route->getActionName(),
                'middleware' => array_values(array_map('strval', array_filter((array) $route->middleware(), 'is_scalar'))),
                'params' => self::clean((array) $route->parameters()),
            ],
            'headers' => $headers,
            'query' => self::clean($request->query()),
            'input' => self::clean(array_diff_key($request->all(), $request->query())),
        ];
    }

    /** @return array<string, string|int> */
    public static function environment(): array
    {
        $started = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));

        try {
            $env = (string) config('app.env', '');
            $timezone = (string) config('app.timezone', '');
        } catch (Throwable) {
            $env = $timezone = '';
        }

        return array_filter([
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'os' => PHP_OS_FAMILY,
            'app_env' => $env,
            'timezone' => $timezone,
            'memory_usage' => memory_get_usage(true),
            'memory_peak' => memory_get_peak_usage(true),
            'memory_limit' => (string) ini_get('memory_limit'),
            'included_files' => count(get_included_files()),
            'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
            'time' => date('Y-m-d H:i:s'),
        ], static fn (string|int $v): bool => $v !== '');
    }

    private static function mask(string $key, mixed $value): string
    {
        return preg_match(self::SECRET, $key) === 1 ? self::MASK : self::text($value);
    }

    private static function text(mixed $value): string
    {
        if (is_array($value)) {
            $value = implode(', ', array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '…', $value));
        }

        $text = is_scalar($value) || $value === null ? (string) $value : (is_object($value) ? $value::class : gettype($value));

        return mb_strlen($text) > 300 ? mb_substr($text, 0, 300) . '…' : $text;
    }

    /**
     * @param array<mixed> $data
     * @return array<string, mixed>
     */
    private static function clean(array $data, int $depth = 0): array
    {
        $out = [];

        foreach (array_slice($data, 0, 60, true) as $key => $value) {
            $key = (string) $key;

            if (preg_match(self::SECRET, $key) === 1) {
                $out[$key] = self::MASK;
            } elseif (is_array($value)) {
                $out[$key] = $depth >= 3 ? '[…]' : self::clean($value, $depth + 1);
            } else {
                $out[$key] = self::text($value);
            }
        }

        return $out;
    }
}
