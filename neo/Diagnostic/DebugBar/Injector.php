<?php

declare(strict_types=1);

namespace Neo\Diagnostic\DebugBar;

use Neo\Network\Cookie\CookieValue;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;

/**
 * Последний шаг запроса: собирает данные, сохраняет их и встраивает панель.
 *
 *  - HTML-ответ: перед </body> вставляются стили, JSON с данными и скрипт панели;
 *  - всё остальное (XHR, JSON, редирект): в заголовке X-Neo-Debug-Id уходит id сохранённых данных,
 *    а панель на странице сама их забирает (fetch/XHR перехватываются, на редиректе ставится кука-подсказка).
 */
final class Injector
{
    public static function process(Request $request, Response $response, Recorder $rec): Response
    {
        if (self::skip($request)) {
            return $response;
        }

        $rec->paused = true;
        $payload = Collector::build($request, $response, $rec);
        $json = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);

        if ($json === false) {
            return $response;
        }

        $kind = self::htmlKind($request, $response);

        if ($kind === 'html') {
            # Данные страницы уже внутри неё; на диск пишем, чтобы панель могла их найти (история, редиректы).
            Store::put($rec->id, $json);

            return self::inject($response, $rec->id, $json);
        }

        Store::put($rec->id, $json);
        $response->header('X-Neo-Debug-Id', $rec->id);
        $response->header('Access-Control-Expose-Headers', 'X-Neo-Debug-Id', false);

        if ($response->isRedirection()) {
            # Следующая страница заберёт данные редиректа (у него обычно и лежат dump() и SQL формы).
            $response->withCookie(new CookieValue('neo_debug_last', $rec->id, time() + 60, '/', null, false, false, 'lax'));
        }

        return $response;
    }

    /** Доступна ли панель этому клиенту (allow_ips) и подключаем ли мы её к этому пути. */
    public static function allowed(?string $ip): bool
    {
        $allow = (array) DebugBar::config('allow_ips', []);

        if ($allow === []) {
            return true;
        }

        foreach ($allow as $rule) {
            if (self::ipMatches((string) $ip, (string) $rule)) {
                return true;
            }
        }

        return false;
    }

    private static function skip(Request $request): bool
    {
        if (!self::allowed($request->ip())) {
            return true;
        }

        $path = trim($request->path(), '/');

        foreach ((array) DebugBar::config('ignore', []) as $pattern) {
            if (fnmatch(trim((string) $pattern, '/'), $path)) {
                return true;
            }
        }

        return false;
    }

    private static function htmlKind(Request $request, Response $response): string
    {
        if ($response->isStreamed() || $response->isEmpty() || $request->method() === 'HEAD' || $response->isRedirection()) {
            return 'other';
        }

        $type = strtolower((string) $response->headers()->get('Content-Type', ''));

        if ($type !== '' && !str_contains($type, 'text/html') && !str_contains($type, 'application/xhtml')) {
            return 'other';
        }

        if ($request->ajax() && $type === '') {
            return 'other';
        }

        $content = $response->getContent();

        return $content !== '' && ($type !== '' || str_contains($content, '<')) ? 'html' : 'other';
    }

    private static function inject(Response $response, string $id, string $json): Response
    {
        $route = '/' . trim((string) DebugBar::config('route', '_neo/debugbar'), '/');
        $nonce = self::nonce();
        $attr = $nonce === null ? '' : ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES) . '"';
        $v = self::assetVersion();

        $snippet = "\n<!-- Neo DebugBar -->\n"
            . '<script type="application/json" id="neo-debugbar-data"' . $attr . '>' . $json . '</script>'
            . '<div id="neo-debugbar" data-route="' . $route . '" data-id="' . $id . '" data-css="' . $route . '/assets/bar.css?v=' . $v . '"></div>'
            . '<script src="' . $route . '/assets/bar.js?v=' . $v . '" defer' . $attr . '></script>' . "\n";

        $content = $response->getContent();
        $position = strripos($content, '</body>');

        $content = $position === false
            ? $content . $snippet
            : substr($content, 0, $position) . $snippet . substr($content, $position);

        $response->setContent($content);
        $response->header('Content-Length', (string) strlen($content));
        $response->header('X-Neo-Debug-Id', $id);

        return $response;
    }

    private static function nonce(): ?string
    {
        try {
            $csp = config('security.headers.csp');

            return is_string($csp) && $csp !== '' && function_exists('csp_nonce') ? (string) csp_nonce() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function assetVersion(): string
    {
        static $version = null;

        return $version ??= substr(md5((string) @filemtime(__DIR__ . '/Resources/bar.js') . (string) @filemtime(__DIR__ . '/Resources/bar.css')), 0, 8);
    }

    private static function ipMatches(string $ip, string $rule): bool
    {
        if ($rule === '*' || $rule === $ip) {
            return true;
        }

        if (!str_contains($rule, '/') || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        [$subnet, $bits] = explode('/', $rule, 2);
        $a = @inet_pton($ip);
        $b = @inet_pton($subnet);

        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);

        if ($bytes > 0 && substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }
}
