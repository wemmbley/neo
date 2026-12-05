<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Profiler;

use Modules\Admin\Plugins\Http\Pages;
use Neo\Diagnostic\Profiler\Arms;
use Neo\Diagnostic\Profiler\ProfileStore;
use Neo\Diagnostic\Profiler\Profiler;
use Neo\Network\Http\Request;
use Neo\Network\Http\Routing\Router;

/**
 * Мониторинг → Профилировщик: профили конкретного роута (граф вызовов, самое долгое).
 * JSON-эндпоинты для admin-monitor-profiler.js. Доступ: профилировщик включён и пользователь root или admin.
 */
final class ProfilerController
{
    private const array SKIP_METHODS = ['HEAD', 'OPTIONS'];

    /** Страница плагина: вкладка с роутом, графом вызовов и историей запусков. */
    public function index(Request $request): mixed
    {
        [$admin, $plugin] = Pages::open($request, 'profiler');

        abort_unless(ProfilerAccess::enabled(), 404);

        $base = 'monitoring/profiler';
        $config = [
            'routes' => $admin->url($base . '/routes'),
            'runs' => $admin->url($base . '/runs'),
            'run' => $admin->url($base . '/run'),
            'arm' => $admin->url($base . '/arm'),
            'disarm' => $admin->url($base . '/disarm'),
            'forget' => $admin->url($base . '/forget'),
            'admin' => '/' . trim((string) config('admin.url', 'admin'), '/'),
        ];

        return Pages::render($request, $admin, $plugin, 'admin::Plugins.Profiler.Page', [
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
        ]);
    }

    /** Роуты с профилями, зарегистрированные роуты, взведённые роуты и состояние xhprof. */
    public function routes(Request $request): mixed
    {
        $store = $this->open($request);

        return response()->json([
            'stored' => $store->routes(),
            'registered' => $this->registered(),
            'armed' => array_map(static fn (array $a): array => ['key' => $a['key'], 'left' => $a['left'], 'until' => $a['until']], Arms::all($store->dir())),
            'deep' => $this->deep(),
        ]);
    }

    public function runs(Request $request): mixed
    {
        $store = $this->open($request);
        $slug = (string) $request->query('slug', '');

        abort_unless($store->valid($slug), 404);

        return response()->json(['runs' => $store->runs($slug)]);
    }

    public function run(Request $request): mixed
    {
        $store = $this->open($request);
        $report = $store->run((string) $request->query('slug', ''), (string) $request->query('id', ''));

        abort_if($report === null, 404);

        return response()->json(['report' => $report]);
    }

    /** Взвести роут: профиль следующих N запросов к нему запишется. */
    public function arm(Request $request): mixed
    {
        $store = $this->open($request);
        $deep = $this->deep();

        abort_unless($deep['available'], 422, (string) $deep['problem']);

        $key = (string) $request->input('key', '');
        $route = $this->findRegistered($key);

        abort_if($route === null, 422, 'Такого роута нет в приложении.');

        Arms::arm(
            $store->dir(),
            $route['key'],
            $route['method'],
            $route['uri'],
            max(1, min(20, (int) $request->input('count', 1))),
            max(30, min(3600, (int) $request->input('ttl', 600))),
        );

        return response()->json(['ok' => true, 'url' => $route['uri'], 'method' => $route['method']]);
    }

    public function disarm(Request $request): mixed
    {
        $store = $this->open($request);

        Arms::disarm($store->dir(), (string) $request->input('key', ''));

        return response()->json(['ok' => true]);
    }

    /** Удалить запуск (id) или все запуски роута (без id). */
    public function forget(Request $request): mixed
    {
        $store = $this->open($request);
        $id = (string) $request->input('id', '');

        $store->forget((string) $request->input('slug', ''), $id === '' ? null : $id);

        return response()->json(['ok' => true]);
    }

    private function open(Request $request): ProfileStore
    {
        [$admin] = Pages::open($request, 'profiler');

        abort_unless(ProfilerAccess::enabled(), 404);
        abort_unless(ProfilerAccess::allows($admin->user()), 403);

        return ProfileStore::fromConfig();
    }

    /** @return array{configured: string, available: bool, driver: ?string, version: ?string, problem: ?string} */
    private function deep(): array
    {
        $s = Profiler::instance()->status();

        return [
            'configured' => $s['configured'],
            'available' => $s['available'],
            'driver' => $s['driver'],
            'version' => $s['version'],
            'problem' => $s['problem'],
        ];
    }

    /**
     * Роуты приложения, которые можно профилировать.
     *
     * @return list<array{key: string, method: string, uri: string, name: string, action: string}>
     */
    private function registered(): array
    {
        $admin = '/' . trim((string) config('admin.url', 'admin'), '/') . '/monitoring/profiler';
        $list = [];

        foreach (kernel(Router::class)->getRoutes()->getRoutes() as $route) {
            $uri = '/' . trim($route->uri(), '/');

            if (str_starts_with($uri, $admin) || str_starts_with($uri, '/Resources')) {
                continue;
            }

            foreach (array_diff($route->methods(), self::SKIP_METHODS) as $method) {
                $key = ProfileStore::key($method, $route->uri());
                $list[$key] = [
                    'key' => $key,
                    'method' => $method,
                    'uri' => $uri,
                    'name' => (string) $route->getName(),
                    'action' => $route->getActionName(),
                ];
            }
        }

        ksort($list);

        return array_slice(array_values($list), 0, 1500);
    }

    /** @return array{key: string, method: string, uri: string, name: string, action: string}|null */
    private function findRegistered(string $key): ?array
    {
        foreach ($this->registered() as $route) {
            if ($route['key'] === $key) {
                return $route;
            }
        }

        return null;
    }
}
