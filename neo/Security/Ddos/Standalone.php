<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/**
 * Вход для классического PHP (FPM, Apache, `php -S`): подключается первой строкой public/index.php,
 * до загрузки фреймворка. Ничего не знает про контейнер, роутер и БД: при редиректе на капчу
 * приложение вообще не стартует.
 *
 *   require_once $root . '/neo/Security/Ddos/Standalone.php';
 *   \Neo\Security\Ddos\Standalone::guard($root);
 */
final class Standalone
{
    private const array FILES = [
        'Mode', 'Verdict', 'Detector', 'Settings', 'CostTable', 'Store/Store', 'Store/MemoryStore', 'Store/FileStore',
        'Store/ApcuStore', 'Reputation', 'CostDetector', 'PassToken', 'Captcha', 'GateRequest', 'GateResponse',
        'SettingsSource', 'Gate', 'GateFactory',
    ];

    /** Ответ гейта отправлен и скрипт завершён (exit) или запрос разрешён (return). Любой сбой гейта пропускает запрос. */
    public static function guard(string $basePath): void
    {
        try {
            self::load($basePath);

            $gate = GateFactory::make($basePath);
            $request = self::capture();
            $response = $gate->handle($request);
        } catch (\Throwable $e) {
            error_log('[ddos] гейт пропущен: ' . $e::class . ': ' . $e->getMessage());

            return;
        }

        if ($response === null) {
            $started = microtime(true);

            register_shutdown_function(static function () use ($gate, $request, $started): void {
                try {
                    $gate->finish($request, (microtime(true) - $started) * 1000);
                } catch (\Throwable) {
                }
            });

            return;
        }

        self::emit($response);

        exit;
    }

    private static function load(string $basePath): void
    {
        $dir = __DIR__;

        require_once dirname($dir, 1) . '/Proxy/IpMatcher.php';

        foreach (self::FILES as $file) {
            require_once $dir . '/' . $file . '.php';
        }
    }

    public static function capture(): GateRequest
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (is_string($value) && str_starts_with((string) $key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $key, 5)))] = $value;
            }
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $question = strpos($uri, '?');
        $post = [];

        foreach ($_POST as $key => $value) {
            if (is_string($value)) {
                $post[(string) $key] = $value;
            }
        }

        $cookies = [];

        foreach ($_COOKIE as $key => $value) {
            if (is_string($value)) {
                $cookies[(string) $key] = $value;
            }
        }

        return new GateRequest(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $question === false ? $uri : substr($uri, 0, $question),
            $question === false ? '' : substr($uri, $question + 1),
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            $headers,
            $cookies,
            $post,
            ($v = strtolower((string) ($_SERVER['HTTPS'] ?? ''))) !== '' && $v !== 'off',
        );
    }

    private static function emit(GateResponse $response): void
    {
        if (headers_sent()) {
            echo $response->body;

            return;
        }

        http_response_code($response->status);

        foreach ($response->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }

        foreach ($response->cookieHeaders() as $line) {
            header('Set-Cookie: ' . $line, false);
        }

        header('Content-Length: ' . strlen($response->body));
        echo $response->body;
    }
}
