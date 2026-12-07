<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Analytics;

use Neo\Network\Http\Request;
use Throwable;

/**
 * Публичный приём событий трекера Compilers: POST <collect_path> (по умолчанию /analytics/collect).
 *
 * Горячий путь: его дёргают посетители сайта, поэтому здесь нет БД, сессий, CSRF и тяжёлых проверок. Один разбор JSON,
 * простая валидация и одна запись в конец файла. Что защищает от мусора:
 *   - лимит размера тела (max_body, 256 КБ) и числа событий в батче (500);
 *   - белый список сайтов (sites), если задан;
 *   - лимитер по IP (middleware throttle:analytics-collect, rate_limit в минуту);
 *   - каждое событие обязано быть объектом с type и ts, слишком большие события отбрасываются;
 *   - дубль батча (повторная доставка) отбрасывается по bid: быстрый кэш на воркер, окончательно при чтении.
 * Ответ всегда 204: клиенту нет смысла повторять отклонённое (по протоколу повторяются только 5xx/408/429).
 * Значения полей форм трекер не отправляет; IP по умолчанию сокращается (anonymize_ip).
 */
final class CollectController
{
    private const MAX_EVENTS = 500;

    private const MAX_EVENT_BYTES = 32768;

    /** @var array<string, true> недавние bid этого воркера */
    private static array $recent = [];

    public function collect(Request $request): mixed
    {
        $plugin = new AnalyticsPlugin();
        $headers = $this->cors($plugin, $request);
        $body = $request->getContent();

        if ($body === '' || strlen($body) > (int) $plugin->settings('max_body', 262144)) {
            return response()->noContent(204, $headers);
        }

        try {
            $batch = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return response()->noContent(204, $headers);
        }

        $site = is_array($batch) ? (string) ($batch['site'] ?? '') : '';
        $sites = (array) $plugin->settings('sites', []);

        if (!is_array($batch) || !is_array($batch['events'] ?? null) || strlen($site) > 64 || ($sites !== [] && !in_array($site, $sites, true))) {
            return response()->noContent(204, $headers);
        }

        $bid = substr((string) ($batch['bid'] ?? ''), 0, 64);

        if ($bid !== '') {
            if (isset(self::$recent[$bid])) {
                return response()->noContent(204, $headers);
            }

            self::$recent[$bid] = true;
            count(self::$recent) > 5000 && self::$recent = array_slice(self::$recent, -2500, null, true);
        }

        $events = [];

        foreach (array_slice($batch['events'], 0, self::MAX_EVENTS) as $event) {
            if (!is_array($event) || !is_string($event['type'] ?? null) || strlen($event['type']) > 24 || !is_numeric($event['ts'] ?? null)) {
                continue;
            }

            if (strlen((string) json_encode($event, JSON_UNESCAPED_UNICODE)) > self::MAX_EVENT_BYTES) {
                continue;
            }

            $events[] = $event;
        }

        if ($events === []) {
            return response()->noContent(204, $headers);
        }

        $store = EventStore::fromConfig();

        try {
            $store->append([
                'bid' => $bid,
                'site' => $site,
                'vid' => substr((string) ($batch['vid'] ?? ''), 0, 64),
                'sid' => substr((string) ($batch['sid'] ?? ''), 0, 64),
                'uid' => isset($batch['uid']) ? substr((string) $batch['uid'], 0, 64) : null,
                'sent' => (int) ($batch['sent'] ?? 0),
                'sdk' => substr((string) ($batch['sdk'] ?? ''), 0, 24),
                'env' => $this->env($batch['env'] ?? null),
                'ip' => $this->ip($request, (bool) $plugin->settings('anonymize_ip', true)),
                'ua' => substr((string) $request->header('User-Agent', ''), 0, 200),
                'recv' => (int) (microtime(true) * 1000),
                'events' => $events,
            ]);

            # Чистка старых файлов: изредка и по случаю, чтобы не заводить отдельный планировщик.
            random_int(1, 2000) === 1 && $store->prune();
        } catch (Throwable $e) {
            # Хранилище недоступно (диск, права): 503, трекер повторит позже.
            return response()->noContent(503, $headers);
        }

        return response()->noContent(204, $headers);
    }

    /** Предзапрос CORS. Трекер шлёт text/plain и обходится без него, но свои клиенты могут слать application/json. */
    public function preflight(Request $request): mixed
    {
        return response()->noContent(204, $this->cors(new AnalyticsPlugin(), $request) + ['Access-Control-Max-Age' => '86400']);
    }

    /** @return array<string, string> */
    private function cors(AnalyticsPlugin $plugin, Request $request): array
    {
        $origins = (array) $plugin->settings('origins', ['*']);
        $origin = (string) $request->header('Origin', '');
        $allow = in_array('*', $origins, true) ? '*' : (in_array($origin, $origins, true) ? $origin : '');

        return $allow === '' ? [] : [
            'Access-Control-Allow-Origin' => $allow,
            'Access-Control-Allow-Methods' => 'POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type',
            'Vary' => 'Origin',
        ];
    }

    /**
     * Окружение клиента: только известные скалярные поля (экран, язык, часовой пояс и т.д.), строки обрезаются.
     *
     * @return array<string, scalar>
     */
    private function env(mixed $env): array
    {
        $out = [];

        foreach (['sw', 'sh', 'vw', 'vh', 'dpr', 'lang', 'tz', 'touch', 'conn', 'host'] as $key) {
            if (is_array($env) && isset($env[$key]) && is_scalar($env[$key])) {
                $out[$key] = is_string($env[$key]) ? substr($env[$key], 0, 64) : $env[$key];
            }
        }

        return $out;
    }

    /** IPv4: последний октет в 0; IPv6: оставляем первые 48 бит. */
    private function ip(Request $request, bool $anonymize): string
    {
        $ip = (string) $request->ip();

        if (!$anonymize || $ip === '') {
            return $ip;
        }

        $bin = @inet_pton($ip);

        if ($bin === false) {
            return '';
        }

        $keep = strlen($bin) === 4 ? 3 : 6;
        $masked = substr($bin, 0, $keep) . str_repeat("\0", strlen($bin) - $keep);

        return (string) inet_ntop($masked);
    }
}
