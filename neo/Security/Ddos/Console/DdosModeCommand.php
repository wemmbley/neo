<?php

declare(strict_types=1);

namespace Neo\Security\Ddos\Console;

use Neo\Foundation\Config\Env;
use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Kernel\Kernel;
use Neo\Security\Ddos\GateFactory;
use Neo\Security\Ddos\Mode;
use Neo\Security\Ddos\SettingsSource;

/**
 * Показывает или переключает аварийный режим защиты от DDoS.
 *
 *   php cli ddos:mode              текущий режим
 *   php cli ddos:mode critical     DDOS_EMERGENCY=critical в .env + флаг для nginx
 *   php cli ddos:mode none         отбой тревоги
 *
 * Запущенные серверы подхватят .env сами (в течение секунды), перезапуск не нужен.
 */
class DdosModeCommand extends Command
{
    protected string $signature = 'ddos:mode {mode? : none | warning | critical}';

    protected string $description = 'Показывает или меняет режим защиты от DDoS (DDOS_EMERGENCY)';

    public bool $disableMounting = true;

    public function __construct(private readonly Kernel $kernel)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $path = $this->kernel->envPath() ?? $this->kernel->basePath('.env');
        $requested = $this->argument('mode');

        if ($requested !== null && $requested !== '') {
            if (!in_array(strtolower((string) $requested), ['none', 'warning', 'critical'], true)) {
                $this->error("Режим «{$requested}» не существует: none, warning или critical.");

                return self::INVALID;
            }

            try {
                Env::writeToFile($path, 'DDOS_EMERGENCY', strtolower((string) $requested));
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        $source = new SettingsSource($path, $this->kernel->basePath(GateFactory::STATE_DIR), 0);
        $mode = $source->settings()->mode;

        $this->info('DDOS_EMERGENCY=' . $mode->value);

        if ($mode === Mode::Critical) {
            $this->warn('Аварийный режим: без капчи не пускаем никого. Флаг для nginx: ' . $source->stateDir() . '/critical.flag');
        }

        return self::SUCCESS;
    }
}
