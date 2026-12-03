<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/**
 * Все настройки защиты одним неизменяемым объектом. Собирается из .env (ключи DDOS_*), см. README.MD.
 *
 * Класс не зависит от остального фреймворка: гейт работает ДО загрузки приложения.
 */
final class Settings
{
    /** Адреса Cloudflare (https://www.cloudflare.com/ips/). Обновляйте при изменении списка. */
    public const array CLOUDFLARE = [
        '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '104.16.0.0/13', '104.24.0.0/14',
        '108.162.192.0/18', '131.0.72.0/22', '141.101.64.0/18', '162.158.0.0/15', '172.64.0.0/13',
        '173.245.48.0/20', '188.114.96.0/20', '190.93.240.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public const array LOOPBACK = ['127.0.0.0/8', '::1'];

    /** Редиректы, которые разрешено использовать для отправки на капчу. */
    public const array REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    /**
     * @param list<string>          $except        пути без проверки (вебхуки, ACME): `webhooks/*`
     * @param list<string>          $allowPeers    разрешённые адреса TCP-соединения (замок источника); пусто = не проверять
     * @param list<string>          $trustedProxies кому верим в X-Forwarded-For / CF-Connecting-IP
     * @param array<string, int>    $costRules     шаблон пути => стоимость
     */
    public function __construct(
        public readonly Mode $mode = Mode::None,
        public readonly int $redirectStatus = 307,
        public readonly string $prefix = '/__shield',
        public readonly string $secret = '',
        public readonly int $passTtl = 21600,
        public readonly int $captchaTtl = 180,
        public readonly int $captchaLength = 4,
        public readonly int $captchaMaxFails = 5,
        public readonly int $window = 60,
        public readonly int $limitCost = 600,
        public readonly int $limitRequests = 300,
        public readonly int $limitHeavy = 30,
        public readonly int $heavyCost = 5,
        public readonly int $flagTtl = 86400,
        public readonly int $challengeEvery = 5,
        public readonly int $slowMs = 100,
        public readonly array $costRules = [],
        public readonly array $except = [],
        public readonly array $allowPeers = [],
        public readonly array $trustedProxies = [],
        public readonly string $store = 'auto',
        public readonly int $tableSize = 65536,
        public readonly string $stateDir = '',
    ) {}

    /**
     * @param array<string, string> $env значения (уже слитые: .env поверх переменных окружения)
     */
    public static function fromEnv(array $env, string $secret = '', string $stateDir = ''): self
    {
        $int = static fn (string $key, int $default, int $min, int $max): int => max($min, min($max, isset($env[$key]) && is_numeric($env[$key]) ? (int) $env[$key] : $default));

        $status = $int('DDOS_REDIRECT_STATUS', 307, 0, 999);
        $prefix = '/' . trim((string) ($env['DDOS_PATH'] ?? '/__shield'), '/');

        return new self(
            mode: Mode::parse($env['DDOS_EMERGENCY'] ?? $env['DDOS_EMERGNECY'] ?? null), # вторая форма: частая опечатка
            redirectStatus: in_array($status, self::REDIRECT_STATUSES, true) ? $status : 307,
            prefix: $prefix === '/' ? '/__shield' : $prefix,
            secret: $secret,
            passTtl: $int('DDOS_PASS_TTL', 21600, 60, 30 * 86400),
            captchaTtl: $int('DDOS_CAPTCHA_TTL', 180, 30, 3600),
            captchaLength: $int('DDOS_CAPTCHA_LENGTH', 4, 3, 8),
            captchaMaxFails: $int('DDOS_CAPTCHA_MAX_FAILS', 5, 1, 100),
            window: $int('DDOS_WINDOW', 60, 5, 3600),
            limitCost: $int('DDOS_LIMIT_COST', 600, 1, 10_000_000),
            limitRequests: $int('DDOS_LIMIT_REQUESTS', 300, 1, 10_000_000),
            limitHeavy: $int('DDOS_LIMIT_HEAVY', 30, 1, 10_000_000),
            heavyCost: $int('DDOS_HEAVY_COST', 5, 1, 1000),
            flagTtl: $int('DDOS_FLAG_TTL', 86400, 60, 30 * 86400),
            challengeEvery: $int('DDOS_CHALLENGE_EVERY', 5, 1, 1000),
            slowMs: $int('DDOS_SLOW_MS', 100, 0, 60000),
            costRules: self::rules((string) ($env['DDOS_COSTS'] ?? '')),
            except: self::list((string) ($env['DDOS_EXCEPT'] ?? '')),
            allowPeers: self::networks((string) ($env['DDOS_ALLOW_PEERS'] ?? '')),
            trustedProxies: self::networks((string) ($env['TRUSTED_PROXIES'] ?? '')),
            store: strtolower(trim((string) ($env['DDOS_STORE'] ?? 'auto'))) ?: 'auto',
            tableSize: $int('DDOS_TABLE_SIZE', 65536, 1024, 16_777_216),
            stateDir: $stateDir,
        );
    }

    /**
     * Список через запятую; слова `cloudflare` и `loopback` разворачиваются в адреса.
     *
     * @return list<string>
     */
    private static function networks(string $value): array
    {
        return self::expand(self::list($value));
    }

    /**
     * Разворачивает слова `cloudflare` и `loopback` в адреса, остальное оставляет как есть.
     *
     * @param list<string> $items
     * @return list<string>
     */
    public static function expand(array $items): array
    {
        $result = [];

        foreach ($items as $item) {
            $result = [...$result, ...match (strtolower($item)) {
                'cloudflare', 'cf' => self::CLOUDFLARE,
                'loopback', 'local' => self::LOOPBACK,
                default => [$item],
            }];
        }

        return array_values(array_unique($result));
    }

    /** @return list<string> */
    private static function list(string $value): array
    {
        $items = preg_split('/[\s,]+/', trim($value, " \t\r\n\"'"), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values($items);
    }

    /**
     * `search*=5;reports/*=20` => ['search*' => 5, 'reports/*' => 20]. Пробелы вокруг игнорируются.
     *
     * @return array<string, int>
     */
    private static function rules(string $value): array
    {
        $rules = [];

        foreach (preg_split('/[;\n]+/', trim($value, " \t\r\n\"'"), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $pair) {
            $eq = strrpos($pair, '=');

            if ($eq === false) {
                continue;
            }

            $pattern = trim(substr($pair, 0, $eq));
            $cost = trim(substr($pair, $eq + 1));

            if ($pattern !== '' && ctype_digit($cost)) {
                $rules[ltrim($pattern, '/')] = (int) $cost;
            }
        }

        return $rules;
    }
}
