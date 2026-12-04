<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Logs;

/**
 * Чтение лог-файлов приложения (app/Storage/Logs) с конца, постранично, без загрузки файла целиком.
 *
 * Формат записи (FileReportDriver): `[2026-12-02 10:00:00] error: Сообщение {"ip":"203.0.113.7",...}`; сообщение
 * может занимать несколько строк, JSON-контекст всегда в конце последней строки. Запись начинается со строки-заголовка
 * `[дата] уровень: `, всё до следующего заголовка принадлежит ей.
 *
 * Производительность: файл читается блоками по 64 КБ от конца к началу. Страница из N записей стоит чтения примерно
 * N записей, а не файла; поиск с фильтром ограничен бюджетом байт (max_scan), после которого возвращается курсор
 * `next` (смещение начала самой старой просмотренной записи) и страница «Ещё» продолжает оттуда.
 * Файлы читаются только на чтение, имя файла проходит белый список и realpath внутри папки логов.
 */
final class LogReader
{
    private const HEADER = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] ([A-Za-z]+): /m';

    private const CHUNK = 65536;

    /** Длина текста одной записи, выше которой хвост обрезается (гигантские трассы не раздувают ответ). */
    private const ENTRY_LIMIT = 24000;

    public function __construct(
        private readonly string $dir,
        private readonly int $maxScan = 8 * 1024 * 1024,
    ) {}

    /** @return list<array{name: string, size: int, mtime: int}> новые сверху */
    public function files(): array
    {
        $out = [];

        foreach (glob(rtrim($this->dir, '/') . '/*') ?: [] as $path) {
            $name = basename($path);

            if (is_file($path) && !is_link($path) && preg_match('/^[A-Za-z0-9._-]+\.log(\.\d+)?$/', $name) === 1) {
                $out[] = ['name' => $name, 'size' => (int) filesize($path), 'mtime' => (int) filemtime($path)];
            }
        }

        usort($out, static fn (array $a, array $b): int => $b['mtime'] <=> $a['mtime'] ?: strcmp($b['name'], $a['name']));

        return $out;
    }

    /** Полный путь по имени из списка files(); null — имя не из списка (в том числе попытка выйти из папки). */
    public function resolve(string $name): ?string
    {
        foreach ($this->files() as $file) {
            if ($file['name'] === $name) {
                $path = realpath(rtrim($this->dir, '/') . '/' . $name);
                $root = realpath($this->dir);

                return $path !== false && $root !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR) ? $path : null;
            }
        }

        return null;
    }

    /**
     * Страница записей, новые сверху.
     *
     * @param array{level?: string, q?: string, ip?: string, from?: int} $filters level: список через запятую; from: unix-время
     * @param int|null $before смещение начала записи, перед которой читаем (null — с конца файла)
     * @return array{entries: list<array<string, mixed>>, next: int|null, size: int}
     */
    public function page(string $path, array $filters, ?int $before, int $limit): array
    {
        $size = (int) filesize($path);
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return ['entries' => [], 'next' => null, 'size' => $size];
        }

        $levels = array_filter(array_map('strtolower', array_map('trim', explode(',', (string) ($filters['level'] ?? '')))));
        $needle = (string) ($filters['q'] ?? '');
        $ip = (string) ($filters['ip'] ?? '');
        $from = (int) ($filters['from'] ?? 0);

        $pos = max(0, min($size, $before ?? $size));
        $buffer = '';
        $entries = [];
        $scanned = 0;
        $boundary = $pos;
        $done = false;

        while (!$done && $pos > 0 && $scanned < $this->maxScan) {
            $read = min(self::CHUNK, $pos);
            $pos -= $read;
            fseek($handle, $pos);
            $buffer = (string) fread($handle, $read) . $buffer;
            $scanned += $read;

            if ($pos > 0) {
                # Всё до первого заголовка в блоке — хвост записи, заголовок которой ещё не прочитан.
                if (preg_match(self::HEADER, $buffer, $m, PREG_OFFSET_CAPTURE) !== 1 || $m[0][1] === 0) {
                    continue;
                }

                $cut = $m[0][1];
                $complete = substr($buffer, $cut);
                $buffer = substr($buffer, 0, $cut);
            } else {
                $complete = $buffer;
                $buffer = '';
            }

            $start = $pos + strlen($buffer);
            $texts = preg_split('/(?=^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] [A-Za-z]+: )/m', $complete, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $offsets = [];

            foreach ($texts as $i => $text) {
                $offsets[$i] = $start;
                $start += strlen($text);
            }

            for ($i = count($texts) - 1; $i >= 0; $i--) {
                $text = $texts[$i];
                $boundary = $offsets[$i];

                if (($needle !== '' && stripos($text, $needle) === false) || ($ip !== '' && !str_contains($text, $ip))) {
                    continue;
                }

                $entry = $this->parse($text, $offsets[$i]);

                if ($entry === null) {
                    continue;
                }

                if ($from > 0 && $entry['time'] < $from) {
                    $done = true;
                    $boundary = 0;
                    break;
                }

                if (($levels !== [] && !in_array($entry['level'], $levels, true)) || ($ip !== '' && $entry['ip'] !== $ip)) {
                    continue;
                }

                $entries[] = $entry;

                if (count($entries) >= $limit) {
                    $done = true;
                    break;
                }
            }
        }

        fclose($handle);

        # Следующая страница: с начала самой старой просмотренной записи. null — файл дочитан до начала.
        # Бюджет вышел, а заголовок не нашёлся (одна запись больше бюджета): идём на прочитанную границу, а не стоим на месте.
        $next = $done ? $boundary : ($pos === 0 ? null : min($boundary, $pos + strlen($buffer)));

        return ['entries' => $entries, 'next' => $next !== null && $next > 0 ? $next : null, 'size' => $size];
    }

    /**
     * Сводка по хвосту файла (последние $bytes байт): уровни, почасовая гистограмма, частые IP и сообщения.
     *
     * @return array<string, mixed>
     */
    public function summary(string $path, int $bytes = 4 * 1024 * 1024): array
    {
        $size = (int) filesize($path);
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return ['levels' => [], 'hours' => [], 'ips' => [], 'messages' => [], 'paths' => [], 'total' => 0, 'partial' => false, 'bytes' => 0];
        }

        $offset = max(0, $size - $bytes);
        fseek($handle, $offset);
        $text = (string) fread($handle, $bytes);
        fclose($handle);

        # Начало среза может попасть в середину записи: отбрасываем всё до первого заголовка.
        if ($offset > 0) {
            $text = preg_match(self::HEADER, $text, $m, PREG_OFFSET_CAPTURE) === 1 ? substr($text, $m[0][1]) : '';
        }

        $levels = $hours = $ips = $messages = $paths = [];
        $total = 0;
        $now = time();

        foreach (preg_split('/(?=^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] [A-Za-z]+: )/m', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $chunk) {
            $e = $this->parse($chunk, 0);

            if ($e === null) {
                continue;
            }

            $total++;
            $levels[$e['level']] = ($levels[$e['level']] ?? 0) + 1;

            if ($now - $e['time'] < 86400) {
                $hour = (int) floor(($now - $e['time']) / 3600);
                $hours[$hour] = ($hours[$hour] ?? 0) + 1;
            }

            if ($e['ip'] !== '') {
                $ips[$e['ip']] = ($ips[$e['ip']] ?? 0) + 1;
            }

            $key = mb_substr(preg_replace('/\d{3,}/', '#', $e['message']) ?? '', 0, 140);
            $messages[$key] = ($messages[$key] ?? 0) + 1;

            if ($e['path'] !== '') {
                $paths[$e['path']] = ($paths[$e['path']] ?? 0) + 1;
            }
        }

        arsort($levels);
        arsort($ips);
        arsort($messages);
        arsort($paths);

        $series = [];

        for ($h = 23; $h >= 0; $h--) {
            $series[] = ['hours_ago' => $h, 'n' => $hours[$h] ?? 0];
        }

        $top = static fn (array $list): array => array_map(
            static fn (string|int $k, int $n): array => ['key' => (string) $k, 'n' => $n],
            array_keys(array_slice($list, 0, 10, true)),
            array_values(array_slice($list, 0, 10, true)),
        );

        return [
            'total' => $total, 'levels' => $levels, 'hours' => $series, 'ips' => $top($ips), 'messages' => $top($messages),
            'paths' => $top($paths), 'partial' => $offset > 0, 'bytes' => strlen($text),
        ];
    }

    /**
     * Разбор одной записи. null — текст не похож на запись.
     *
     * @return array{offset: int, ts: string, time: int, level: string, message: string, context: array<string, mixed>|null, ip: string, method: string, path: string, exception: array<string, mixed>|null, truncated: bool}|null
     */
    public function parse(string $text, int $offset): ?array
    {
        $text = rtrim($text, "\r\n");

        if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] ([A-Za-z]+): (.*)$/s', $text, $m) !== 1) {
            return null;
        }

        $truncated = strlen($m[3]) > self::ENTRY_LIMIT;
        $rest = $truncated ? substr($m[3], 0, self::ENTRY_LIMIT) : $m[3];
        [$message, $context] = $this->split($rest, $truncated);
        $request = is_array($context['request'] ?? null) ? $context['request'] : [];
        $exception = is_array($context['exception'] ?? null) ? $context['exception'] : null;

        return [
            'offset' => $offset,
            'ts' => $m[1],
            'time' => (int) strtotime($m[1]),
            'level' => strtolower($m[2]),
            'message' => $message,
            'context' => $context,
            'ip' => (string) ($context['ip'] ?? $request['ip'] ?? ''),
            'method' => (string) ($context['method'] ?? $request['method'] ?? ''),
            'path' => (string) ($context['path'] ?? $request['path'] ?? ''),
            'exception' => $exception,
            'truncated' => $truncated,
        ];
    }

    /**
     * Отделяет JSON-контекст от текста сообщения: контекст — валидный JSON-объект в конце последней строки.
     *
     * @return array{0: string, 1: array<string, mixed>|null}
     */
    private function split(string $rest, bool $truncated): array
    {
        if ($truncated) {
            return [$rest, null];
        }

        $nl = strrpos($rest, "\n");
        $line = $nl === false ? $rest : substr($rest, $nl + 1);
        $base = $nl === false ? 0 : $nl + 1;
        $offset = 0;

        while (($at = strpos($line, '{', $offset)) !== false) {
            $candidate = substr($line, $at);
            $data = json_decode($candidate, true);

            if (is_array($data) && ($at === 0 || $line[$at - 1] === ' ')) {
                return [rtrim(substr($rest, 0, $base + $at)), $data];
            }

            $offset = $at + 1;
        }

        return [$rest, null];
    }
}
