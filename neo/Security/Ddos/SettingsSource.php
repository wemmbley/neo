<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/**
 * Читает DDOS_* прямо из файла .env и перечитывает его при изменении (не чаще раза в секунду).
 * Поэтому аварийный режим включается правкой одной строки, без перезапуска Swoole и воркеров.
 *
 * Приоритет: значение из .env, затем переменная окружения процесса.
 *
 * Побочный эффект: файл-флаг `<stateDir>/critical.flag` существует ровно тогда, когда режим critical.
 * Его проверяет nginx (`if (-f ...)`), так что прокси следует за .env без перезагрузки конфига.
 */
final class SettingsSource
{
    private ?Settings $settings = null;
    private string $signature = '';
    private int $checkedAt = 0;

    /** @var array<string, string>|null */
    private ?array $processEnv;

    /**
     * @param array<string, string>|null $processEnv null = getenv()
     */
    public function __construct(
        private readonly string $envFile,
        private readonly string $stateDir,
        private readonly int $reloadEvery = 1,
        ?array $processEnv = null,
    ) {
        $this->processEnv = $processEnv;
    }

    public function stateDir(): string
    {
        return $this->stateDir;
    }

    public function settings(?int $now = null): Settings
    {
        $now ??= time();

        if ($this->settings !== null && $now - $this->checkedAt < $this->reloadEvery) {
            return $this->settings;
        }

        $this->checkedAt = $now;

        clearstatcache(true, $this->envFile);
        $signature = is_file($this->envFile) ? (string) @filemtime($this->envFile) . ':' . (string) @filesize($this->envFile) : 'none';

        if ($this->settings !== null && $signature === $this->signature) {
            return $this->settings;
        }

        $first = $this->settings === null;
        $env = $this->read();
        $settings = Settings::fromEnv($env, $this->secret($env), $this->stateDir);

        if ($first || $settings->mode !== $this->settings?->mode) {
            $this->syncFlag($settings->mode);
        }

        $this->signature = $signature;

        return $this->settings = $settings;
    }

    /** @return array<string, string> */
    private function read(): array
    {
        $env = [];

        foreach ($this->processEnv ?? (getenv() ?: []) as $key => $value) {
            if (is_string($value) && (str_starts_with((string) $key, 'DDOS_') || in_array($key, ['TRUSTED_PROXIES', 'APP_KEY'], true))) {
                $env[(string) $key] = $value;
            }
        }

        $raw = is_file($this->envFile) ? @file_get_contents($this->envFile) : false;

        foreach (preg_split('/\R/u', (string) $raw) ?: [] as $line) {
            if (preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m) !== 1) {
                continue;
            }

            if (str_starts_with($m[1], 'DDOS_') || in_array($m[1], ['TRUSTED_PROXIES', 'APP_KEY'], true)) {
                $env[$m[1]] = self::unquote($m[2]);
            }
        }

        return $env;
    }

    private static function unquote(string $value): string
    {
        $value = trim($value);

        if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
            $end = strrpos($value, $value[0]);

            return $end > 0 ? stripcslashes(substr($value, 1, $end - 1)) : substr($value, 1);
        }

        # Без кавычек комментарий начинается с « #».
        return trim((string) preg_replace('/\s+#.*$/', '', $value));
    }

    /**
     * DDOS_SECRET, иначе производная от APP_KEY, иначе случайный ключ в stateDir (создаётся один раз).
     *
     * @param array<string, string> $env
     */
    private function secret(array $env): string
    {
        if (($env['DDOS_SECRET'] ?? '') !== '') {
            return $env['DDOS_SECRET'];
        }

        if (($env['APP_KEY'] ?? '') !== '') {
            return hash('sha256', 'neo-ddos|' . $env['APP_KEY']);
        }

        $file = $this->stateDir . '/secret.key';
        $existing = is_file($file) ? trim((string) @file_get_contents($file)) : '';

        if ($existing !== '') {
            return $existing;
        }

        $generated = bin2hex(random_bytes(32));

        if (!is_dir($this->stateDir)) {
            @mkdir($this->stateDir, 0775, true);
        }

        # Если параллельный процесс успел раньше, берём его ключ.
        if (@file_put_contents($file, $generated, LOCK_EX) !== false) {
            @chmod($file, 0600);
        }

        return trim((string) @file_get_contents($file)) ?: $generated;
    }

    private function syncFlag(Mode $mode): void
    {
        $flag = $this->stateDir . '/critical.flag';

        try {
            if ($mode === Mode::Critical) {
                if (!is_file($flag)) {
                    if (!is_dir($this->stateDir)) {
                        @mkdir($this->stateDir, 0775, true);
                    }

                    @file_put_contents($flag, (string) time());
                }
            } elseif (is_file($flag)) {
                @unlink($flag);
            }
        } catch (\Throwable) {
            # Флаг нужен только nginx; сбой записи не должен мешать приложению.
        }
    }
}
