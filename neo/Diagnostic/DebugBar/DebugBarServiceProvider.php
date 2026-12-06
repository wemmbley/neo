<?php

declare(strict_types=1);

namespace Neo\Diagnostic\DebugBar;

use Neo\Foundation\Config\Config;
use Neo\Foundation\Kernel\ServiceProvider;

/**
 * Подключает дебагбар, только если APP_DEBUGBAR=true: иначе не регистрируется ни маршрут, ни хук,
 * и `DebugBar::$on` остаётся false. Консоль панель не использует.
 */
final class DebugBarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->loadConfig(base_path('app/Config/DebugBar.php'), 'debugbar');

        /** @var Config $config */
        $config = $this->make(Config::class);

        if (PHP_SAPI === 'cli' && !filter_var(getenv('NEO_DEBUGBAR_CLI') ?: false, FILTER_VALIDATE_BOOL)) {
            return;
        }

        if (!filter_var($config->get('debugbar.enabled', false), FILTER_VALIDATE_BOOL)) {
            return;
        }

        DebugBar::enable((array) $config->get('debugbar', []));
        $this->loadRoutes(__DIR__ . '/routes.php');
    }
}
