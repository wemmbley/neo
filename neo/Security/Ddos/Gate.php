<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

use Neo\Security\Ddos\Store\Store;
use Neo\Security\Proxy\IpMatcher;

/**
 * Гейт: самое первое, что видит запрос. Работает ДО фреймворка (без контейнера, сессий и БД) и либо
 * отвечает сам (редирект на капчу, страница капчи, 403), либо возвращает null: «пропустить».
 *
 *   none      ничего не делает (только замок источника, если задан DDOS_ALLOW_PEERS)
 *   warning   считает стоимость запросов по IP; нарушителя помечает на 24 часа и отправляет на капчу
 *             (сразу, затем каждый N-й запрос)
 *   critical  без пропуска (подписанные cookie после капчи) не пускает никого
 *
 * Обнаружение (Detector) и применение (этот класс) разделены.
 */
final class Gate
{
    private readonly Detector $detector;
    private readonly Reputation $reputation;

    /** @param \Closure(): int|null $clock */
    public function __construct(
        private readonly SettingsSource $source,
        Store $store,
        ?Detector $detector = null,
        private readonly ?\Closure $clock = null,
    ) {
        $this->detector = $detector ?? new CostDetector($store);
        $this->reputation = new Reputation($store);
    }

    public function settings(): Settings
    {
        return $this->source->settings($this->now());
    }

    public function handle(GateRequest $request): ?GateResponse
    {
        $s = $this->settings();
        $now = $this->now();

        if ($s->allowPeers !== [] && !IpMatcher::matches($request->peer, $s->allowPeers)) {
            return new GateResponse(403, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'], $request->method === 'HEAD' ? '' : "Forbidden\n");
        }

        $path = self::normalize($request->path);

        if ($path === $s->prefix || str_starts_with($path, $s->prefix . '/')) {
            return $this->shield($request, $s, $now, substr($path, strlen($s->prefix)));
        }

        if (!$s->mode->active() || $this->excepted($path, $s)) {
            return null;
        }

        $ip = $this->clientIp($request, $s);

        if ($ip === null) {
            return null; # адрес не определить: лучше пропустить, чем закрыть сайт всем
        }

        if ($s->mode === Mode::Critical) {
            return PassToken::valid($request->cookies, $ip, $s->secret, $now) ? null : $this->challenge($request, $s);
        }

        [$cost, $heavy] = CostTable::classify($request->method, $path, $s);
        $verdict = $this->detector->inspect($ip, $cost, $heavy, $now, $s);

        if ($verdict->suspicious) {
            $this->reputation->flag($ip, $now, $s->flagTtl);
        }

        if ($this->reputation->flaggedUntil($ip, $now) > 0 && $this->reputation->dueForChallenge($ip, $now, $s->challengeEvery)) {
            return $this->challenge($request, $s);
        }

        return null;
    }

    /** После ответа приложения: медленные запросы дороже (реальное потребление, а не только путь). */
    public function finish(GateRequest $request, float $elapsedMs): void
    {
        $s = $this->settings();

        if ($s->mode !== Mode::Warning || $s->slowMs <= 0 || $elapsedMs < $s->slowMs) {
            return;
        }

        $ip = $this->clientIp($request, $s);

        if ($ip === null || $this->excepted(self::normalize($request->path), $s)) {
            return;
        }

        $now = $this->now();

        if ($this->detector->settle($ip, (int) floor($elapsedMs / $s->slowMs), $now, $s)->suspicious) {
            $this->reputation->flag($ip, $now, $s->flagTtl);
        }
    }

    /**
     * IP клиента: адрес соединения, а если оно от доверенного прокси, то первый чужой адрес справа в
     * X-Forwarded-For (Cloudflare: CF-Connecting-IP). Нормализован так же, как пишет nginx.
     */
    public function clientIp(GateRequest $request, ?Settings $s = null): ?string
    {
        $s ??= $this->settings();
        $ip = $request->peer;

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        if ($s->trustedProxies !== [] && IpMatcher::matches($ip, $s->trustedProxies)) {
            $cf = trim($request->header('cf-connecting-ip'));

            if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) {
                $ip = $cf;
            } else {
                $chain = array_map('trim', explode(',', $request->header('x-forwarded-for')));
                $client = null;

                foreach (array_reverse($chain) as $hop) {
                    if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                        break; # мусор в цепочке: дальше влево верить нельзя
                    }

                    $client = $hop;

                    if (!IpMatcher::matches($hop, $s->trustedProxies)) {
                        break;
                    }
                }

                $ip = $client ?? $ip;
            }
        }

        $packed = @inet_pton($ip);

        return $packed === false ? null : (string) inet_ntop($packed);
    }

    // ------------------------------------------------------------ капча

    private function shield(GateRequest $r, Settings $s, int $now, string $sub): GateResponse
    {
        $return = self::safeReturn((string) ($r->post['r'] ?? self::query($r, 'r')), $s->prefix);

        if (!$s->mode->active()) {
            # Аварийный режим выключен: застрявшего на капче возвращаем обратно.
            return $this->redirect(303, $return);
        }

        $ip = $this->clientIp($r, $s);

        if ($ip === null) {
            return $this->text(400, "Bad Request\n");
        }

        return match ($sub) {
            '/captcha' => $this->page($r, $s, $now, $ip, $return),
            '/captcha.svg' => $this->image($r, $s, $now, $ip),
            '/verify' => $r->method === 'POST' ? $this->verify($r, $s, $now, $ip, $return) : $this->text(405, "Method Not Allowed\n", ['Allow' => 'POST']),
            default => $this->text(404, "Not Found\n"),
        };
    }

    private function page(GateRequest $r, Settings $s, int $now, string $ip, string $return): GateResponse
    {
        $token = Captcha::issue($ip, $now, $s->secret, $s->captchaTtl);
        $q = '?r=' . rawurlencode($return);
        $html = Captcha::page(
            $s->prefix . '/captcha.svg?c=' . $token,
            $token,
            $return,
            $s->prefix . '/verify',
            self::query($r, 'e') === '1',
            $this->language($r),
            $s->captchaLength,
            $s->prefix . '/captcha' . $q,
        );

        return new GateResponse(200, self::pageHeaders('text/html; charset=utf-8') + [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
            'X-Frame-Options' => 'DENY',
        ], $r->method === 'HEAD' ? '' : $html);
    }

    private function image(GateRequest $r, Settings $s, int $now, string $ip): GateResponse
    {
        $token = self::query($r, 'c');

        if (!Captcha::wellFormed($token, $now, $s->captchaTtl)) {
            return $this->text(400, "Bad Request\n");
        }

        return new GateResponse(200, self::pageHeaders('image/svg+xml; charset=utf-8') + [
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ], $r->method === 'HEAD' ? '' : Captcha::svg($token, $ip, $s->secret, $s->captchaLength));
    }

    private function verify(GateRequest $r, Settings $s, int $now, string $ip, string $return): GateResponse
    {
        if ($this->reputation->captchaLocked($ip, $now, $s->captchaMaxFails)) {
            return $this->text(429, "Too Many Attempts\n", ['Retry-After' => '60']);
        }

        $ok = Captcha::verify((string) ($r->post['c'] ?? ''), (string) ($r->post['a'] ?? ''), $ip, $s->secret, $now, $s->captchaTtl, $s->captchaLength);

        if (!$ok) {
            $this->reputation->captchaFailed($ip, $now);

            return $this->redirect(303, $s->prefix . '/captcha?e=1&r=' . rawurlencode($return));
        }

        $this->reputation->solved($ip);

        $expires = $now + $s->passTtl;
        $secure = $this->secure($r, $s);
        $response = $this->redirect(303, $return);

        return new GateResponse($response->status, $response->headers, '', [
            ['name' => PassToken::SIGNATURE, 'value' => PassToken::sign($ip, $expires, $s->secret), 'expires' => $expires, 'secure' => $secure],
            ['name' => PassToken::EXPIRES, 'value' => (string) $expires, 'expires' => $expires, 'secure' => $secure],
        ]);
    }

    /** Отправка на капчу: временный редирект без кэширования (после отбоя тревоги браузер не «залипнет»). */
    private function challenge(GateRequest $r, Settings $s): GateResponse
    {
        $location = $s->prefix . '/captcha?r=' . rawurlencode(in_array($r->method, ['GET', 'HEAD'], true) ? self::safeReturn($r->uri(), $s->prefix) : '/');

        # Скриптам (fetch/XHR за JSON) редирект на HTML не нужен: даём машиночитаемый отказ.
        $accept = strtolower($r->header('accept'));

        if (($accept !== '' && !str_contains($accept, 'text/html') && !str_contains($accept, '*/*')) || strtolower($r->header('x-requested-with')) === 'xmlhttprequest') {
            return new GateResponse(403, self::pageHeaders('application/json') + ['X-Shield' => 'captcha', 'Location' => $location], json_encode(['error' => 'captcha_required', 'location' => $location]));
        }

        return $this->redirect(in_array($r->method, ['GET', 'HEAD'], true) ? $s->redirectStatus : 303, $location);
    }

    private function redirect(int $status, string $location): GateResponse
    {
        return new GateResponse($status, self::pageHeaders('text/plain; charset=utf-8') + ['Location' => $location], '');
    }

    /** @param array<string, string> $extra */
    private function text(int $status, string $body, array $extra = []): GateResponse
    {
        return new GateResponse($status, self::pageHeaders('text/plain; charset=utf-8') + $extra, $body);
    }

    /** @return array<string, string> */
    private static function pageHeaders(string $type): array
    {
        return [
            'Content-Type' => $type,
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ];
    }

    // ------------------------------------------------------------ вспомогательное

    /**
     * Куда вернуть после капчи: только путь своего сайта. `//host`, `/\host`, схемы, переводы строк,
     * не-ASCII и сама страница капчи отбрасываются (защита от open redirect и расщепления заголовка).
     */
    public static function safeReturn(string $value, string $prefix = '/__shield'): string
    {
        if ($value === '' || strlen($value) > 1024 || preg_match('#^/(?![/\\\\])[\x21-\x7e]*$#', $value) !== 1) {
            return '/';
        }

        return $value === $prefix || str_starts_with($value, $prefix . '/') || str_starts_with($value, $prefix . '?') ? '/' : $value;
    }

    private static function normalize(string $path): string
    {
        $path = '/' . ltrim((string) preg_replace('#/{2,}#', '/', $path), '/');

        return strlen($path) > 1 ? rtrim($path, '/') : $path;
    }

    private static function query(GateRequest $r, string $key): string
    {
        parse_str($r->query, $params);
        $value = $params[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    private function excepted(string $path, Settings $s): bool
    {
        foreach (['.well-known/*', 'robots.txt', 'favicon.ico', 'payment/webhook/*', ...$s->except] as $pattern) {
            if (CostTable::glob($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    private function secure(GateRequest $r, Settings $s): bool
    {
        if ($r->tls) {
            return true;
        }

        return $s->trustedProxies !== [] && IpMatcher::matches($r->peer, $s->trustedProxies) && strtolower(trim(explode(',', $r->header('x-forwarded-proto'))[0])) === 'https';
    }

    private function language(GateRequest $r): string
    {
        $lang = strtolower(substr(trim($r->header('accept-language')), 0, 2));

        return in_array($lang, ['ru', 'uk'], true) ? $lang : 'en';
    }

    private function now(): int
    {
        return $this->clock !== null ? (int) ($this->clock)() : time();
    }
}
