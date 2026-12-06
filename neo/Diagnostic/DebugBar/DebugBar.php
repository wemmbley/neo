<?php

declare(strict_types=1);

namespace Neo\Diagnostic\DebugBar;

use Neo\Foundation\Runtime\Context;
use Neo\Network\Http\Exceptions\HttpResponseException;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;
use Throwable;

/**
 * Дебагбар Neo: точка входа и хуки для ядра.
 *
 * Включается флагом APP_DEBUGBAR в .env. Пока он выключен, `DebugBar::$on === false`, и каждая врезка
 * в ядре упирается в одну проверку статического свойства: ни замеров, ни backtrace, ни памяти.
 *
 *     if (DebugBar::$on) { DebugBar::query(...); }
 *
 * Данные одного запроса лежат в {@see Recorder} внутри Context запроса. Вне запроса (CLI, boot) хуки молчат.
 *
 * Своё сообщение в панель (вкладка Messages):
 *
 *     DebugBar::info('Загрузили каталог', ['count' => 120]);
 *     DebugBar::warning('Кэш пуст');
 *     DebugBar::measure('rebuild-index', fn () => $index->rebuild());
 */
final class DebugBar
{
    /** Главный выключатель. true только если APP_DEBUGBAR=true и провайдер зарегистрирован. */
    public static bool $on = false;

    private const string CONTEXT = 'neo.debugbar';

    /** @var array<string, mixed> */
    private static array $config = [];

    /** @param array<string, mixed> $config */
    public static function enable(array $config): void
    {
        self::$config = $config;
        self::$on = true;
    }

    public static function disable(): void
    {
        self::$on = false;
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        return self::$config[$key] ?? $default;
    }

    // ================================================================== жизненный цикл запроса

    public static function begin(Request $request): void
    {
        if (!self::$on) {
            return;
        }

        $now = microtime(true);
        $origin = $now;

        # Классический PHP (FPM): время запроса считаем от его реального старта, чтобы в него вошёл bootstrap.
        $started = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;

        if (is_float($started) && $now - $started >= 0 && $now - $started < 30) {
            $origin = $started;
        }

        Context::set(self::CONTEXT, new Recorder(
            Store::newId((string) $request->ip()),
            $origin,
            $now,
            (int) self::config('max_queries', 1000),
            (int) self::config('max_view_nodes', 3000),
        ));
    }

    public static function end(): void
    {
        if (self::$on) {
            Context::destroy(self::CONTEXT);
        }
    }

    /** Recorder текущего запроса; null: панель выключена, запрос не начат или идёт сборка самой панели. */
    public static function rec(): ?Recorder
    {
        if (!self::$on) {
            return null;
        }

        $recorder = Context::get(self::CONTEXT);

        return $recorder instanceof Recorder && !$recorder->paused ? $recorder : null;
    }

    /** Recorder даже на паузе: для сборки итоговых данных. */
    public static function current(): ?Recorder
    {
        if (!self::$on) {
            return null;
        }

        $recorder = Context::get(self::CONTEXT);

        return $recorder instanceof Recorder ? $recorder : null;
    }

    /**
     * Финальный шаг HttpKernel: собрать данные, сохранить, вставить панель в HTML или выдать id в заголовке.
     */
    public static function decorate(Request $request, Response $response): Response
    {
        $recorder = self::current();

        if ($recorder === null) {
            return $response;
        }

        try {
            return Injector::process($request, $response, $recorder);
        } catch (Throwable $e) {
            # Панель никогда не должна ронять сайт.
            error_log('[debugbar] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            return $response;
        }
    }

    // ================================================================== Messages, dump(), dd()

    /**
     * Нужно ли дампы перехватывать в Messages: панель активна на запросе, а APP_DEBUG=false.
     * При APP_DEBUG=true dump()/dd() работают как раньше (вывод прямо в страницу).
     */
    public static function captures(): bool
    {
        if (!self::$on || PHP_SAPI === 'cli' || self::current() === null) {
            return false;
        }

        return !filter_var(function_exists('config') ? config('app.debug', false) : false, FILTER_VALIDATE_BOOL);
    }

    /** Дамп из Dumper: HTML уже готов. */
    public static function dump(string $html, ?string $source, string $level = 'dump'): void
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return;
        }

        $recorder->messages[] = [
            'level' => $level,
            'kind' => 'html',
            'body' => strlen($html) > 800_000 ? substr($html, 0, 800_000) . '…' : $html,
            'source' => $source,
            't' => $recorder->at(),
        ];
    }

    /**
     * dd() при APP_DEBUGBAR и APP_DEBUG=false: выполнение прерывается, как обычно у dd(),
     * но в ответ уходит страница с панелью (в ней дамп лежит во вкладке Messages), а не пустой обрыв.
     */
    public static function halt(): never
    {
        $json = false;

        try {
            $json = kernel(Request::class)->expectsJson();
        } catch (Throwable) {
        }

        $response = $json
            ? new Response('{"dd":true,"message":"dd() вызван; дамп смотрите в Messages дебагбара (заголовок X-Neo-Debug-Id)."}', 200, ['Content-Type' => 'application/json'])
            : new Response(
                '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                . '<title>dd()</title></head><body style="margin:0;background:#0b0b10;color:#9a9ab0;font:14px system-ui">'
                . '<p style="padding:24px">dd() — выполнение остановлено. Дамп во вкладке <b>Messages</b> внизу.</p></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=UTF-8'],
            );

        throw new HttpResponseException($response);
    }

    /** @param 'log'|'info'|'success'|'warning'|'error'|'debug' $level */
    public static function message(string $level, mixed $message, ?string $label = null): void
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return;
        }

        $frame = Recorder::frames([], 1)[0] ?? null;

        $recorder->messages[] = [
            'level' => $level,
            'kind' => 'value',
            'label' => $label,
            'body' => Collector::scrub($message, 6),
            'source' => $frame === null ? null : $frame['file'] . ':' . $frame['line'],
            't' => $recorder->at(),
        ];
    }

    public static function info(mixed $message, ?string $label = null): void
    {
        self::message('info', $message, $label);
    }

    public static function warning(mixed $message, ?string $label = null): void
    {
        self::message('warning', $message, $label);
    }

    public static function error(mixed $message, ?string $label = null): void
    {
        self::message('error', $message, $label);
    }

    public static function log(mixed $message, ?string $label = null): void
    {
        self::message('log', $message, $label);
    }

    /**
     * Замер участка кода в Timeline: `DebugBar::measure('индекс', fn () => ...)`.
     *
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    public static function measure(string $name, \Closure $callback): mixed
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return $callback();
        }

        $recorder->start($name);

        try {
            return $callback();
        } finally {
            $recorder->stop($name);
        }
    }

    public static function start(string $name): void
    {
        self::rec()?->start($name);
    }

    public static function stop(string $name): void
    {
        self::rec()?->stop($name);
    }

    // ================================================================== SQL

    /**
     * @param array<int|string, mixed> $bindings
     */
    public static function query(string $sql, array $bindings, float $ms, string $connection, string $driver, ?Throwable $error = null): void
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return;
        }

        if (count($recorder->queries) >= $recorder->maxQueries) {
            $recorder->queriesDropped++;

            return;
        }

        $frames = Recorder::frames(['/neo/Information/Persistence/'], 14);

        $recorder->queries[] = [
            'sql' => $sql,
            'bindings' => array_map(static fn (mixed $v): mixed => Collector::scalar($v), array_values($bindings)),
            'ms' => round($ms, 3),
            't' => $recorder->at(microtime(true) - $ms / 1000),
            'conn' => $connection,
            'driver' => $driver,
            'trace' => $frames,
            'view' => $recorder->currentView(),
            'error' => $error?->getMessage(),
        ];
    }

    public static function transaction(string $event, string $connection): void
    {
        $recorder = self::rec();

        if ($recorder !== null) {
            $recorder->dbEvents[] = ['event' => $event, 'conn' => $connection, 't' => $recorder->at()];
        }
    }

    // ================================================================== View

    /** Следующий входящий шаблон будет такого вида: include, component. */
    public static function viewKind(string $kind): void
    {
        $recorder = self::rec();

        if ($recorder !== null) {
            $recorder->pendingKind = $kind;
        }
    }

    /** @param array<string, mixed> $vars */
    public static function viewEnter(string $name, ?string $file, array $vars, ?string $forced = null): ?int
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return null;
        }

        $kind = $forced ?? $recorder->pendingKind ?? ($recorder->nodeStack === [] ? 'root' : 'view');
        $recorder->pendingKind = null;

        $names = array_slice(array_values(array_filter(
            array_keys($vars),
            static fn (int|string $key): bool => !str_starts_with((string) $key, '__') && !in_array($key, ['errors', 'props', 'slots'], true),
        )), 0, 16);

        if (isset($vars['props']) && is_object($vars['props'])) {
            $names = array_slice([...array_map(static fn (string $k): string => 'props.' . $k, array_keys(get_object_vars($vars['props']))), ...$names], 0, 16);
        }

        return $recorder->enter($kind, $name, self::relative($file), $names);
    }

    public static function viewLeave(?int $token): void
    {
        self::rec()?->leave($token);
    }

    /** Директива внутри шаблона: section, slot, push, fragment, cache. */
    public static function directiveEnter(string $kind, string $name): ?int
    {
        return self::rec()?->enter($kind, $name);
    }

    public static function directiveLeaf(string $kind, string $name, string $mark): void
    {
        self::rec()?->leaf($kind, $name, $mark);
    }

    public static function viewCompiled(?int $token, float $ms): void
    {
        $recorder = self::rec();

        if ($recorder !== null && $token !== null && isset($recorder->nodes[$token])) {
            $recorder->nodes[$token]['cm'] = round($ms, 3);
        }
    }

    // ================================================================== Mail

    public static function mail(object $message, string $mime, string $mailer, ?string $path): void
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return;
        }

        # Address::format() кодирует имя в RFC 2047 (=?UTF-8?B?..?=); для человека показываем «Имя <email>».
        $format = static fn (mixed $a): string => is_object($a) && isset($a->email)
            ? (($a->name ?? null) !== null && $a->name !== '' ? $a->name . ' <' . $a->email . '>' : $a->email)
            : (string) $a;
        $addresses = static fn (array $list): array => array_values(array_map($format, $list));

        $frame = Recorder::frames(['/neo/Communication/Mail/', '/neo/Foundation/Queue/'], 1)[0] ?? null;

        $recorder->mails[] = [
            'mailer' => $mailer,
            'from' => isset($message->from) && $message->from !== null ? $format($message->from) : null,
            'to' => $addresses($message->to ?? []),
            'cc' => $addresses($message->cc ?? []),
            'bcc' => $addresses($message->bcc ?? []),
            'reply_to' => $addresses($message->replyTo ?? []),
            'subject' => (string) ($message->subject ?? ''),
            'html' => self::cut($message->html ?? null, 300_000),
            'text' => self::cut($message->text ?? null, 100_000),
            'attachments' => array_map(
                static fn (array $a): array => ['name' => (string) ($a['name'] ?? ''), 'mime' => (string) ($a['mime'] ?? '')],
                (array) ($message->attachments ?? []),
            ),
            'headers' => (array) ($message->headers ?? []),
            'size' => strlen($mime),
            'path' => self::relative($path),
            'source' => $frame === null ? null : $frame['file'] . ':' . $frame['line'],
            't' => $recorder->at(),
        ];
    }

    // ================================================================== Cache

    /**
     * @param string|list<string>|null $key
     */
    public static function cache(string $op, string|array|null $key, ?bool $hit, float $ms, string $store): void
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return;
        }

        if (count($recorder->cache) >= 2000) {
            $recorder->cacheDropped++;

            return;
        }

        $frame = Recorder::frames(['/neo/Information/Cache/'], 1)[0] ?? null;

        $recorder->cache[] = [
            'op' => $op,
            'key' => $key,
            'hit' => $hit,
            'ms' => round($ms, 3),
            'store' => $store,
            'source' => $frame === null ? null : $frame['file'] . ':' . $frame['line'],
            't' => $recorder->at(),
        ];
    }

    // ================================================================== Models

    /** Событие модели: retrieved (из БД), created, updated, deleted. Ключ достаётся безопасно (частичный select). */
    public static function model(object $model, string $event): void
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return;
        }

        $class = $model::class;
        $key = null;

        try {
            $key = $model->getKey();
        } catch (Throwable) {
        }

        $entry = &$recorder->models[$class];
        $entry ??= ['retrieved' => 0, 'created' => 0, 'updated' => 0, 'deleted' => 0, 'keys' => []];
        $entry[$event]++;

        if ($key !== null && count($entry['keys']) < 40) {
            $entry['keys'][] = Collector::scalar($key);
        }
    }

    // ================================================================== Gate

    /**
     * @param array<int, mixed> $arguments
     */
    public static function gateBegin(string $ability, array $arguments, mixed $user): ?int
    {
        $recorder = self::rec();

        if ($recorder === null) {
            return null;
        }

        $frame = null;

        foreach (Recorder::frames(['/neo/Security/Authorization/'], 10) as $candidate) {
            if ($candidate['app']) {
                $frame = $candidate;
                break;
            }

            $frame ??= $candidate;
        }

        $index = count($recorder->gates);
        $recorder->gates[] = [
            'ability' => $ability,
            'args' => array_map(static fn (mixed $a): string => Collector::describe($a), $arguments),
            'user' => $user === null ? null : Collector::describe($user),
            'allowed' => null,
            'message' => null,
            'via' => null,
            'ms' => 0.0,
            't' => $recorder->at(),
            't0' => microtime(true),
            'source' => $frame === null ? null : $frame['file'] . ':' . $frame['line'],
            'call' => $frame['call'] ?? null,
        ];
        $recorder->gateStack[] = $index;

        return $index;
    }

    /** Чем принято решение: before, policy Class@method, ability, none. */
    public static function gateVia(string $via): void
    {
        $recorder = self::rec();

        if ($recorder === null || $recorder->gateStack === []) {
            return;
        }

        $index = end($recorder->gateStack);
        $recorder->gates[$index]['via'] = $via;
    }

    public static function gateEnd(?int $index, bool $allowed, ?string $message): void
    {
        $recorder = self::current();

        if ($recorder === null || $index === null || !isset($recorder->gates[$index])) {
            return;
        }

        $gate = &$recorder->gates[$index];
        $gate['allowed'] = $allowed;
        $gate['message'] = $message;
        $gate['ms'] = round((microtime(true) - $gate['t0']) * 1000, 3);
        unset($gate['t0']);

        array_pop($recorder->gateStack);
    }

    // ================================================================== helpers

    private static function cut(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        return strlen($value) > $max ? substr($value, 0, $max) . "\n… (обрезано)" : $value;
    }

    public static function relative(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return $path;
        }

        try {
            $base = rtrim(str_replace('\\', '/', base_path()), '/');
        } catch (Throwable) {
            return $path;
        }

        $norm = str_replace('\\', '/', $path);

        return str_starts_with($norm, $base . '/') ? substr($norm, strlen($base) + 1) : $norm;
    }
}
