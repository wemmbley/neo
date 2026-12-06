<?php

declare(strict_types=1);

namespace Neo\Diagnostic\DebugBar\Http;

use Neo\Diagnostic\DebugBar\DebugBar;
use Neo\Diagnostic\DebugBar\Injector;
use Neo\Diagnostic\DebugBar\Store;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;

/** Служебные адреса панели: стили и скрипт, сохранённые запросы (для XHR, редиректов и refresh). */
final class DebugBarController
{
    public function asset(Request $request, string $file): Response
    {
        $this->guard($request);

        $types = ['bar.js' => 'application/javascript; charset=UTF-8', 'bar.css' => 'text/css; charset=UTF-8', 'export.js' => 'application/javascript; charset=UTF-8'];

        # Выгрузка для ИИ общая с админкой и страницей исключения: берём единственный исходник из public/Resources/JS.
        $path = $file === 'export.js' ? base_path('public/Resources/JS/neo-profile-export.js') : dirname(__DIR__) . '/Resources/' . $file;

        if (!isset($types[$file]) || !is_file($path)) {
            return new Response('Not found', 404, ['Content-Type' => 'text/plain']);
        }

        return new Response((string) file_get_contents($path), 200, [
            'Content-Type' => $types[$file],
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /** Id запросов этого клиента, появившихся после ?after=<unix-секунды>: кнопка refresh подтягивает чужие XHR и воркеры. */
    public function latest(Request $request): Response
    {
        $this->guard($request);

        $after = max(0, (int) $request->query('after', 0));
        $items = Store::latest((string) $request->ip(), $after);

        return new Response(json_encode(['now' => time(), 'items' => $items]), 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }

    public function show(Request $request, string $id): Response
    {
        $this->guard($request);

        $json = Store::get($id);

        if ($json === null) {
            return new Response('{"error":"Данные запроса не найдены (хранится последние ' . (int) DebugBar::config('keep', 60) . ')."}', 404, ['Content-Type' => 'application/json']);
        }

        return new Response($json, 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }

    private function guard(Request $request): void
    {
        abort_unless(DebugBar::$on && Injector::allowed($request->ip()), 404);
    }
}
