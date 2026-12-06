<?php

declare(strict_types=1);

namespace Neo\Diagnostic\DebugBar;

use Closure;
use JsonSerializable;
use Neo\Diagnostic\Profiler\Profiler;
use Neo\Foundation\Runtime\Runtime;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;
use Neo\Network\Http\Routing\Router;
use Neo\Network\Session\SessionManager;
use Neo\Security\Authentication\AuthContext;
use Neo\Security\Authentication\AuthManager;
use Stringable;
use Throwable;

/**
 * Превращает сырые данные {@see Recorder} и состояние запроса в один JSON-документ для панели.
 * Каждый раздел собирается отдельно и безопасно: сбой одного коллектора не ломает остальные.
 */
final class Collector
{
    public const string HIDDEN = '••• скрыто';

    /** @return array<string, mixed> */
    public static function build(Request $request, Response $response, Recorder $rec): array
    {
        $now = microtime(true);
        $debug = filter_var(config('app.debug', false), FILTER_VALIDATE_BOOL);

        $views = self::views($rec);
        $queries = self::queries($rec);

        return [
            'v' => 1,
            'id' => $rec->id,
            'at' => date('c'),
            'duration' => round(($now - $rec->origin) * 1000, 2),
            'memory' => ['peak' => memory_get_peak_usage(true), 'now' => memory_get_usage(true)],
            'meta' => self::meta($debug),
            'request' => self::safe(fn (): array => self::request($request, $debug)),
            'response' => self::safe(fn (): array => self::response($response, $debug)),
            'route' => self::safe(fn (): array => self::route($request)),
            'session' => self::safe(fn (): array => self::session($request, $debug)),
            'user' => self::safe(fn (): ?array => self::user($request)),
            'views' => $views,
            'queries' => $queries,
            'mails' => self::mails($rec),
            'cache' => self::cache($rec),
            'models' => self::models($rec),
            'gates' => self::gates($rec),
            'messages' => $rec->messages,
            'timeline' => self::timeline($rec, $views, $now),
            'profiler' => self::safe(fn (): ?array => self::profiler()),
            'config' => self::safe(fn (): array => self::environment($debug)),
        ];
    }

    // ================================================================== разделы

    /** @return array<string, mixed> */
    private static function meta(bool $debug): array
    {
        $extensions = get_loaded_extensions();
        natcasesort($extensions);
        $list = [];

        foreach ($extensions as $name) {
            $list[] = ['n' => $name, 'v' => phpversion($name) ?: ''];
        }

        $runtime = 'sync';

        try {
            $runtime = str_contains(strtolower(Runtime::current()::class), 'swoole') ? 'swoole' : 'sync';
        } catch (Throwable) {
        }

        return [
            'neo' => (string) DebugBar::config('neo_version', '3.0'),
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'os' => PHP_OS_FAMILY,
            'runtime' => $runtime,
            'env' => (string) config('app.env', 'production'),
            'debug' => $debug,
            'extensions' => $list,
            'zend' => zend_version(),
            'opcache' => function_exists('opcache_get_status') && (ini_get('opcache.enable') === '1'),
        ];
    }

    /** @return array<string, mixed> */
    private static function request(Request $request, bool $debug): array
    {
        $headers = [];

        foreach ($request->headers()->toArray() as $name => $values) {
            $headers[(string) $name] = self::hide((string) $name, implode(', ', (array) $values));
        }

        $cookies = [];

        foreach ($request->cookies() as $name => $value) {
            $cookies[(string) $name] = self::hide((string) $name, (string) $value, !$debug && preg_match('/sess|auth|remember|login/i', (string) $name) === 1);
        }

        $raw = $request->getContent();
        $body = null;

        if ($raw !== '') {
            $decoded = $request->isJson() ? json_decode($raw, true) : null;
            $body = is_array($decoded) ? self::scrub($decoded, 6) : (strlen($raw) > 4000 ? substr($raw, 0, 4000) . '…' : $raw);
        }

        $files = [];

        foreach ($request->allFiles() as $field => $file) {
            $files[(string) $field] = self::describe($file);
        }

        $server = [];

        foreach ((array) $request->server() as $key => $value) {
            if (!is_scalar($value) || str_starts_with((string) $key, 'HTTP_COOKIE') || str_starts_with((string) $key, 'HTTP_AUTHORIZATION')) {
                continue;
            }

            $server[(string) $key] = self::hide((string) $key, (string) $value);
        }

        ksort($server);

        return [
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'path' => '/' . ltrim($request->path(), '/'),
            'ip' => $request->ip(),
            'ajax' => $request->ajax(),
            'json' => $request->isJson(),
            'scheme' => $request->getScheme(),
            'host' => $request->getHost(),
            'user_agent' => $request->userAgent(),
            'locale' => function_exists('app_locale') ? app_locale() : (string) config('app.locale', ''),
            'headers' => $headers,
            'query' => self::scrub($request->query(), 6),
            'post' => self::scrub($request->post(), 6),
            'body' => $body,
            'cookies' => $cookies,
            'files' => $files,
            'server' => $server,
        ];
    }

    /** @return array<string, mixed> */
    private static function response(Response $response, bool $debug): array
    {
        $headers = [];

        foreach ($response->headers()->toArray() as $name => $values) {
            $headers[(string) $name] = self::hide((string) $name, implode(', ', (array) $values));
        }

        $cookies = [];

        foreach ($response->cookies() as $cookie) {
            $cookies[] = [
                'name' => $cookie->name,
                'value' => $debug ? (strlen($cookie->value) > 200 ? substr($cookie->value, 0, 200) . '…' : $cookie->value) : self::HIDDEN,
                'expires' => $cookie->expires,
                'path' => $cookie->path,
                'domain' => $cookie->domain,
                'secure' => $cookie->secure,
                'http_only' => $cookie->httpOnly,
                'same_site' => $cookie->sameSite,
            ];
        }

        return [
            'status' => $response->getStatusCode(),
            'text' => $response->statusText(),
            'class' => $response::class,
            'headers' => $headers,
            'cookies' => $cookies,
            'size' => strlen($response->isStreamed() ? '' : $response->getContent()),
            'streamed' => $response->isStreamed(),
            'type' => (string) $response->headers()->get('Content-Type', ''),
        ];
    }

    /** @return array<string, mixed> */
    private static function route(Request $request): array
    {
        $route = $request->route();

        if ($route === null) {
            return ['matched' => false, 'controller' => null];
        }

        $controller = null;
        $action = $route->getActionName();
        $file = null;
        $line = null;

        if ($route->isControllerAction()) {
            $class = $route->getControllerClass();
            $method = $route->getControllerMethod();
            $controller = ['class' => $class, 'method' => $method];

            try {
                if ($class !== null && $method !== null && method_exists($class, $method)) {
                    $reflection = new \ReflectionMethod($class, $method);
                    $file = DebugBar::relative($reflection->getFileName() ?: null);
                    $line = $reflection->getStartLine() ?: null;
                }
            } catch (Throwable) {
            }
        } else {
            $uses = $route->getAction('uses');

            if ($uses instanceof Closure) {
                $reflection = new \ReflectionFunction($uses);
                $file = DebugBar::relative($reflection->getFileName() ?: null);
                $line = $reflection->getStartLine() ?: null;
            }
        }

        $middleware = [];

        try {
            $resolved = kernel(Router::class)->gatherRouteMiddleware($route);

            foreach ($resolved as $item) {
                $middleware[] = is_string($item) ? $item : (is_object($item) ? ($item instanceof Closure ? 'Closure' : $item::class) : get_debug_type($item));
            }
        } catch (Throwable) {
        }

        return [
            'matched' => true,
            'name' => $route->getName(),
            'uri' => '/' . ltrim($route->uri(), '/'),
            'methods' => $route->methods(),
            'domain' => $route->getDomain(),
            'action' => $action,
            'controller' => $controller,
            'file' => $file,
            'line' => $line,
            'parameters' => self::scrub($route->parameters(), 4),
            'middleware' => $middleware,
            'wheres' => $route->wheres(),
        ];
    }

    /** @return array<string, mixed> */
    private static function session(Request $request, bool $debug): array
    {
        if (!$request->hasSession()) {
            return ['available' => false, 'started' => false, 'reason' => 'Маршрут вне группы web: сессия не подключена.'];
        }

        $session = $request->session();

        if (!$session->isStarted()) {
            return ['available' => true, 'started' => false, 'reason' => 'Сессия ленивая и в этом запросе не открывалась.'];
        }

        $data = [];

        foreach ($session->all() as $key => $value) {
            $data[(string) $key] = self::hide((string) $key, $value, !$debug && preg_match('/sess|auth|login/i', (string) $key) === 1);
        }

        return [
            'available' => true,
            'started' => true,
            'id' => $debug ? $session->getId() : self::HIDDEN,
            'driver' => $session->driver()::class,
            'data' => self::scrub($data, 6),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function user(Request $request): ?array
    {
        if (!class_exists(AuthManager::class)) {
            return null;
        }

        $auth = kernel(AuthManager::class);
        $guardName = $auth->defaultGuard();
        $user = null;
        $context = kernel(AuthContext::class);

        if ($context->resolved($guardName)) {
            $user = $context->get($guardName);
        } elseif ($request->hasSession() && $request->session()->isStarted()) {
            # Пользователь в этом запросе ещё не запрашивался, а сессия есть: достаём его, чтобы панель показала вход.
            $user = $auth->guard()->user();
        }

        if ($user === null) {
            return ['guard' => $guardName, 'authenticated' => false];
        }

        if (method_exists($user, 'toArray')) {
            $attributes = $user->toArray();
        } elseif ($user instanceof JsonSerializable) {
            $attributes = (array) $user->jsonSerialize();
        } else {
            $attributes = get_object_vars($user);
        }

        $roles = [];

        try {
            if (method_exists($user, 'getRoleNames')) {
                $roles = array_values(array_map('strval', (array) $user->getRoleNames()));
            }
        } catch (Throwable) {
        }

        return [
            'guard' => $guardName,
            'authenticated' => true,
            'id' => self::scalar($user->getAuthIdentifier()),
            'class' => $user::class,
            'roles' => $roles,
            'attributes' => self::scrub($attributes, 4),
        ];
    }

    // ------------------------------------------------------------------ View

    /** @return array<string, mixed> */
    private static function views(Recorder $rec): array
    {
        $children = [];
        $roots = [];

        foreach ($rec->nodes as $i => $node) {
            $parent = $node['p'];

            if ($parent === null) {
                $roots[] = $i;
            } else {
                $children[$parent][] = $i;
            }
        }

        $templates = 0;
        $maxDepth = 0;
        $build = null;
        $build = function (int $i, int $depth) use (&$build, $rec, $children, &$templates, &$maxDepth): array {
            $node = $rec->nodes[$i];
            $maxDepth = max($maxDepth, $depth);
            $kids = [];
            $sum = 0.0;

            foreach ($children[$i] ?? [] as $child) {
                $kids[] = $built = $build($child, $depth + 1);
                $sum += (float) ($built['d'] ?? 0);
            }

            if (in_array($node['k'], ['root', 'view', 'include', 'component', 'extends'], true)) {
                $templates++;
            }

            $total = (float) ($node['d'] ?? 0.0);

            return [
                'k' => $node['k'],
                'n' => $node['n'],
                'f' => $node['f'],
                's' => $node['s'],
                'd' => round($total, 3),
                'self' => round(max(0.0, $total - $sum), 3),
                'cm' => $node['cm'],
                'v' => $node['v'],
                'x' => $node['x'],
                'ch' => $kids,
            ];
        };

        $tree = [];
        $total = 0.0;

        foreach ($roots as $i) {
            $tree[] = $built = $build($i, 0);

            if ($built['k'] === 'root') {
                $total += $built['d'];
            }
        }

        return [
            'tree' => $tree,
            'count' => $templates,
            'depth' => $maxDepth,
            'ms' => round($total, 3),
            'dropped' => $rec->nodesDropped,
        ];
    }

    // ------------------------------------------------------------------ SQL

    /** @return array<string, mixed> */
    private static function queries(Recorder $rec): array
    {
        $slow = (float) DebugBar::config('slow_ms', 50);
        $items = [];
        $seen = [];
        $shapes = [];
        $total = 0.0;
        $errors = 0;

        foreach ($rec->queries as $i => $q) {
            $total += $q['ms'];
            $identity = $q['sql'] . '|' . json_encode($q['bindings'], JSON_PARTIAL_OUTPUT_ON_ERROR);
            $seen[$identity][] = $i;
            $shapes[$q['sql']][] = $i;
            $errors += $q['error'] !== null ? 1 : 0;
        }

        foreach ($rec->queries as $i => $q) {
            $identity = $q['sql'] . '|' . json_encode($q['bindings'], JSON_PARTIAL_OUTPUT_ON_ERROR);
            $dup = count($seen[$identity]);
            $shape = count($shapes[$q['sql']]);
            $first = null;

            foreach ($q['trace'] as $frame) {
                if ($frame['app']) {
                    $first = $frame;
                    break;
                }
            }

            $items[] = [
                'sql' => $q['sql'],
                'run' => self::interpolate($q['sql'], $q['bindings']),
                'bindings' => $q['bindings'],
                'ms' => $q['ms'],
                't' => $q['t'],
                'conn' => $q['conn'],
                'driver' => $q['driver'],
                'type' => strtoupper(strtok(ltrim($q['sql']), " \t\n(") ?: 'SQL'),
                'slow' => $q['ms'] >= $slow,
                'dup' => $dup > 1 ? $dup : 0,
                'n1' => $dup === 1 && $shape >= 4,
                'view' => $q['view'],
                'trace' => $q['trace'],
                'source' => $first ?? ($q['trace'][0] ?? null),
                'error' => $q['error'],
            ];
        }

        $duplicates = 0;

        foreach ($seen as $group) {
            $duplicates += count($group) > 1 ? count($group) - 1 : 0;
        }

        return [
            'items' => $items,
            'events' => $rec->dbEvents,
            'count' => count($items),
            'ms' => round($total, 3),
            'duplicates' => $duplicates,
            'errors' => $errors,
            'dropped' => $rec->queriesDropped,
            'slow_ms' => $slow,
        ];
    }

    /** @param array<int, mixed> $bindings */
    public static function interpolate(string $sql, array $bindings): string
    {
        if ($bindings === []) {
            return $sql;
        }

        $i = 0;

        return (string) preg_replace_callback('/\?/', static function () use (&$i, $bindings): string {
            if (!array_key_exists($i, $bindings)) {
                return '?';
            }

            $v = $bindings[$i++];

            return match (true) {
                $v === null => 'NULL',
                is_bool($v) => $v ? '1' : '0',
                is_int($v), is_float($v) => (string) $v,
                default => "'" . str_replace("'", "''", (string) $v) . "'",
            };
        }, $sql);
    }

    // ------------------------------------------------------------------ остальное

    /** @return array<string, mixed> */
    private static function mails(Recorder $rec): array
    {
        return ['items' => $rec->mails, 'count' => count($rec->mails)];
    }

    /** @return array<string, mixed> */
    private static function cache(Recorder $rec): array
    {
        $reads = $writes = $deletes = $hits = $misses = 0;

        foreach ($rec->cache as $op) {
            $n = is_array($op['key']) ? max(1, count($op['key'])) : 1;

            switch ($op['op']) {
                case 'get':
                case 'has':
                case 'pull':
                case 'many':
                case 'remember':
                case 'rememberForever':
                    $reads += $n;

                    if ($op['hit'] === true) {
                        $hits += $n;
                    } elseif ($op['hit'] === false) {
                        $misses += $n;
                    }
                    break;
                case 'forget':
                case 'flush':
                    $deletes += $n;
                    break;
                default:
                    $writes += $n;
            }
        }

        return [
            'ops' => $rec->cache,
            'reads' => $reads,
            'writes' => $writes,
            'deletes' => $deletes,
            'hits' => $hits,
            'misses' => $misses,
            'dropped' => $rec->cacheDropped,
        ];
    }

    /** @return array<string, mixed> */
    private static function models(Recorder $rec): array
    {
        $items = [];
        $total = 0;

        foreach ($rec->models as $class => $m) {
            $items[] = ['class' => $class] + $m;
            $total += $m['retrieved'] + $m['created'] + $m['updated'] + $m['deleted'];
        }

        usort($items, static fn (array $a, array $b): int => $b['retrieved'] <=> $a['retrieved']);

        return ['items' => $items, 'classes' => count($items), 'total' => $total];
    }

    /** @return array<string, mixed> */
    private static function gates(Recorder $rec): array
    {
        $allowed = $denied = 0;

        foreach ($rec->gates as $gate) {
            $gate['allowed'] === true ? $allowed++ : $denied++;
        }

        return ['items' => $rec->gates, 'count' => count($rec->gates), 'allowed' => $allowed, 'denied' => $denied];
    }

    /**
     * @param array<string, mixed> $views
     * @return list<array<string, mixed>>
     */
    private static function timeline(Recorder $rec, array $views, float $now): array
    {
        $out = [];
        $bootstrap = round(($rec->begin - $rec->origin) * 1000, 3);

        if ($bootstrap > 0.05) {
            $out[] = ['n' => 'Bootstrap', 't' => 0.0, 'd' => $bootstrap, 'k' => 'core'];
        }

        $action = null;

        foreach ($rec->marks as $mark) {
            if ($mark['n'] === 'action') {
                $action = $mark;
            }
        }

        $startHandle = round(($rec->begin - $rec->origin) * 1000, 3);

        if ($action !== null) {
            $out[] = ['n' => 'Routing + middleware', 't' => $startHandle, 'd' => round(max(0.0, $action['t'] - $startHandle), 3), 'k' => 'core'];
            $out[] = ['n' => 'Action (controller)', 't' => $action['t'], 'd' => $action['d'], 'k' => 'action'];
        }

        foreach ($views['tree'] as $root) {
            if ($root['k'] === 'root') {
                $out[] = ['n' => 'View: ' . $root['n'], 't' => $root['s'], 'd' => $root['d'], 'k' => 'view'];
            }
        }

        foreach ($rec->marks as $mark) {
            if ($mark['n'] !== 'action') {
                $out[] = ['n' => $mark['n'], 't' => $mark['t'], 'd' => $mark['d'], 'k' => 'custom'];
            }
        }

        usort($out, static fn (array $a, array $b): int => $a['t'] <=> $b['t']);

        return $out;
    }

    /** @return array<string, mixed>|null */
    private static function profiler(): ?array
    {
        $profiler = Profiler::instance();

        if (!$profiler->enabled()) {
            return null;
        }

        $snapshot = $profiler->snapshot();

        if ($snapshot === null) {
            return null;
        }

        $report = $snapshot['reports']['xhprof'] ?? $snapshot['reports']['container'] ?? null;

        if ($report !== null) {
            $report['flat'] = array_slice($report['flat'] ?? [], 0, 150);
            $budget = 1200;
            $report['tree'] = isset($report['tree']) ? self::pruneTree($report['tree'], 0, $budget) : null;
        }

        return [
            'mode' => $snapshot['mode'],
            'deep' => $snapshot['deep'],
            'report' => $report,
        ];
    }

    /**
     * Дерево вызовов профилировщика: оставляем самое тяжёлое, чтобы документ не раздувался.
     *
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    private static function pruneTree(array $node, int $depth, int &$budget): array
    {
        $children = $node['ch'] ?? [];
        $node['ch'] = [];

        if ($depth >= 32 || $children === []) {
            return $node;
        }

        usort($children, static fn (array $a, array $b): int => ($b['v'] ?? 0) <=> ($a['v'] ?? 0));

        foreach ($children as $child) {
            if ($budget <= 0) {
                break;
            }

            $budget--;
            $node['ch'][] = self::pruneTree($child, $depth + 1, $budget);
        }

        return $node;
    }

    /** @return array<string, mixed> */
    private static function environment(bool $debug): array
    {
        $pick = static function (string $key, mixed $default = null): mixed {
            try {
                return config($key, $default);
            } catch (Throwable) {
                return $default;
            }
        };

        return [
            'APP_ENV' => (string) $pick('app.env', 'production'),
            'APP_DEBUG' => $debug,
            'APP_DEBUGBAR' => true,
            'APP_PROFILER' => filter_var($pick('profiler.enabled', false), FILTER_VALIDATE_BOOL),
            'APP_TIMEZONE' => date_default_timezone_get(),
            'APP_LOCALE' => (string) $pick('app.locale', ''),
            'DB_CONNECTION' => (string) $pick('database.default', ''),
            'CACHE_ENABLED' => filter_var($pick('cache.enabled', false), FILTER_VALIDATE_BOOL),
            'CACHE_STORE' => (string) $pick('cache.default', ''),
            'SESSION_DRIVER' => (string) $pick('session.driver', ''),
            'MAIL_MAILER' => (string) $pick('mail.default', ''),
            'QUEUE_CONNECTION' => (string) $pick('queue.default', ''),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'display_errors' => ini_get('display_errors'),
            'error_reporting' => error_reporting(),
        ];
    }

    // ================================================================== утилиты

    /**
     * @param Closure(): mixed $callback
     * @return mixed
     */
    private static function safe(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            return ['error' => $e::class . ': ' . $e->getMessage()];
        }
    }

    public static function masked(string $key): bool
    {
        foreach ((array) DebugBar::config('mask', []) as $needle) {
            if ($needle !== '' && stripos($key, (string) $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    public static function hide(string $key, mixed $value, bool $force = false): mixed
    {
        return $force || self::masked($key) ? self::HIDDEN : $value;
    }

    /** Любое значение в безопасный для JSON вид: рекурсия с ограничением, секреты спрятаны. */
    public static function scrub(mixed $value, int $depth = 5): mixed
    {
        if (is_array($value)) {
            if ($depth <= 0) {
                return '[array:' . count($value) . ']';
            }

            $out = [];
            $n = 0;

            foreach ($value as $key => $item) {
                if (++$n > 200) {
                    $out['…'] = '+' . (count($value) - 200) . ' ещё';
                    break;
                }

                $out[$key] = is_string($key) && self::masked($key) ? self::HIDDEN : self::scrub($item, $depth - 1);
            }

            return $out;
        }

        if (is_object($value)) {
            if ($depth <= 0) {
                return self::describe($value);
            }

            if ($value instanceof \UnitEnum) {
                return $value::class . '::' . $value->name;
            }

            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d H:i:s P');
            }

            if ($value instanceof Closure) {
                return 'Closure';
            }

            if ($value instanceof Stringable) {
                return (string) $value;
            }

            if (method_exists($value, 'toArray')) {
                try {
                    return ['__class' => $value::class] + (array) self::scrub($value->toArray(), $depth - 1);
                } catch (Throwable) {
                }
            }

            return ['__class' => $value::class] + (array) self::scrub(get_object_vars($value), $depth - 1);
        }

        return self::scalar($value);
    }

    public static function scalar(mixed $value): mixed
    {
        return match (true) {
            $value === null, is_bool($value), is_int($value) => $value,
            is_float($value) => is_finite($value) ? $value : (string) $value,
            is_string($value) => strlen($value) > 2000 ? substr($value, 0, 2000) . '…(' . strlen($value) . ' байт)' : (mb_check_encoding($value, 'UTF-8') ? $value : 'b64:' . base64_encode(substr($value, 0, 200))),
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof Stringable => (string) $value,
            is_resource($value) => 'resource(' . get_resource_type($value) . ')',
            is_object($value) => self::describe($value),
            default => get_debug_type($value),
        };
    }

    /** Короткое описание значения: `App\Models\User#5`, `string "abc"`, `array(3)`. */
    public static function describe(mixed $value): string
    {
        if (is_object($value)) {
            $key = null;

            try {
                if (method_exists($value, 'getKey')) {
                    $key = $value->getKey();
                } elseif (method_exists($value, 'getAuthIdentifier')) {
                    $key = $value->getAuthIdentifier();
                }
            } catch (Throwable) {
            }

            return $value::class . ($key !== null && is_scalar($key) ? '#' . $key : '');
        }

        return match (true) {
            is_string($value) => class_exists($value, false) ? $value . '::class' : '"' . (strlen($value) > 60 ? substr($value, 0, 60) . '…' : $value) . '"',
            is_array($value) => 'array(' . count($value) . ')',
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            default => (string) $value,
        };
    }
}
