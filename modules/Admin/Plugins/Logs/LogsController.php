<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Logs;

use Modules\Admin\Plugins\Http\Pages;
use Neo\Network\Http\Request;

final class LogsController
{
    public function index(Request $request): mixed
    {
        [$admin, $plugin] = Pages::open($request, 'logs');

        $config = [
            'data' => $admin->url('monitoring/logs/data'),
            'summary' => $admin->url('monitoring/logs/summary'),
            'files' => $admin->url('monitoring/logs/files'),
            'download' => $admin->url('monitoring/logs/download'),
            'source' => $admin->url('monitoring/logs/source'),
            'pageSize' => max(10, min(200, (int) $plugin->settings('page_size', 50))),
        ];

        return Pages::render($request, $admin, $plugin, 'admin::Plugins.Logs.Page', [
            'config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
        ]);
    }

    public function files(Request $request): mixed
    {
        [, $plugin] = Pages::open($request, 'logs');

        return response()->json(['files' => $plugin->reader()->files()]);
    }

    public function data(Request $request): mixed
    {
        [, $plugin] = Pages::open($request, 'logs');
        $reader = $plugin->reader();
        $path = $this->file($reader, $request);

        if ($path === null) {
            return response()->json(['entries' => [], 'next' => null, 'size' => 0, 'file' => null]);
        }

        $before = $request->query('before');
        $result = $reader->page($path, [
            'level' => substr((string) $request->query('level', ''), 0, 80),
            'q' => substr(trim((string) $request->query('q', '')), 0, 200),
            'ip' => substr(trim((string) $request->query('ip', '')), 0, 64),
            'from' => max(0, (int) $request->query('from', 0)),
        ], $before === null || $before === '' ? null : max(0, (int) $before), max(10, min(200, (int) $request->query('limit', 50))));

        return response()->json($result + ['file' => basename($path)]);
    }

    public function summary(Request $request): mixed
    {
        [, $plugin] = Pages::open($request, 'logs');
        $reader = $plugin->reader();
        $path = $this->file($reader, $request);

        return response()->json($path === null ? ['total' => 0, 'levels' => [], 'hours' => [], 'ips' => [], 'messages' => [], 'paths' => [], 'partial' => false, 'bytes' => 0] : $reader->summary($path));
    }

    public function download(Request $request): mixed
    {
        [, $plugin] = Pages::open($request, 'logs');
        $path = $this->file($plugin->reader(), $request);

        abort_if($path === null, 404);

        return response()->download($path, basename($path));
    }

    /**
     * Исходник вокруг строки кадра трассы (раскрытие кадра в журнале, как в Sentry). Только чтение и только то, что
     * безопасно показать: .php внутри проекта. Пути из лога могут быть чужими (лог перенесён с другой машины): тогда 404.
     */
    public function source(Request $request): mixed
    {
        Pages::open($request, 'logs');

        $line = max(1, (int) $request->query('line', 1));
        $path = (string) $request->query('file', '');
        $real = $path === '' ? false : realpath($path);
        $root = realpath(base_path());

        if ($real === false || $root === false || !is_file($real) || !is_readable($real)
            || !str_starts_with(str_replace('\\', '/', $real), rtrim(str_replace('\\', '/', $root), '/') . '/')
            || strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== 'php') {
            return response()->json(['message' => 'Файл недоступен на этом сервере.'], 404);
        }

        $all = @file($real, FILE_IGNORE_NEW_LINES);

        if ($all === false) {
            return response()->json(['message' => 'Не удалось прочитать файл.'], 404);
        }

        $start = max(1, $line - 8);
        $slice = array_slice($all, $start - 1, min(count($all), $line + 8) - $start + 1);

        return response()->json([
            'start' => $start,
            'line' => $line,
            'lines' => array_map(static fn (string $text): string => mb_strlen($text) > 400 ? mb_substr($text, 0, 400) . '…' : $text, $slice),
        ]);
    }

    /** Файл из запроса (?file=) или самый свежий. */
    private function file(LogReader $reader, Request $request): ?string
    {
        $name = (string) $request->query('file', '');

        if ($name === '') {
            $files = $reader->files();
            $name = $files[0]['name'] ?? '';
        }

        return $name === '' ? null : $reader->resolve($name);
    }
}
