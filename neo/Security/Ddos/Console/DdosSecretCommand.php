<?php

declare(strict_types=1);

namespace Neo\Security\Ddos\Console;

use Neo\Foundation\Console\Commands\Command;
use Neo\Foundation\Kernel\Kernel;
use Neo\Security\Ddos\GateFactory;
use Neo\Security\Ddos\SettingsSource;

/** Печатает секрет пропуска: его нужно вписать в nginx (`set $neo_secret "...";`), чтобы прокси проверял cookie сам. */
class DdosSecretCommand extends Command
{
    protected string $signature = 'ddos:secret';

    protected string $description = 'Печатает секрет подписи пропусков для конфига nginx';

    public bool $disableMounting = true;

    public function __construct(private readonly Kernel $kernel)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $path = $this->kernel->envPath() ?? $this->kernel->basePath('.env');
        $source = new SettingsSource($path, $this->kernel->basePath(GateFactory::STATE_DIR), 0);

        $this->line('set $neo_secret "' . $source->settings()->secret . '";');
        $this->comment('Вставьте строку в server { } вашего nginx (см. neo/Security/Ddos/nginx.conf). Секрет не публикуйте.');

        return self::SUCCESS;
    }
}
