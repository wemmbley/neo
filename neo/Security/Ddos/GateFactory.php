<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

use Neo\Security\Ddos\Store\ApcuStore;
use Neo\Security\Ddos\Store\FileStore;
use Neo\Security\Ddos\Store\MemoryStore;
use Neo\Security\Ddos\Store\Store;

/** Собирает Gate для проекта: .env и каталог состояния берутся из корня приложения. */
final class GateFactory
{
    public const string STATE_DIR = 'app/Storage/Ddos';

    /**
     * @param Store|null                 $store      готовое хранилище (Swoole\Table из serve:swoole); null = по DDOS_STORE
     * @param array<string, string>|null $processEnv null = getenv()
     */
    public static function make(string $basePath, ?Store $store = null, ?array $processEnv = null): Gate
    {
        $base = rtrim($basePath, '/\\');
        $source = new SettingsSource($base . '/.env', $base . '/' . self::STATE_DIR, 1, $processEnv);

        return new Gate($source, $store ?? self::store($source->settings(), $source->stateDir()));
    }

    public static function store(Settings $s, string $stateDir): Store
    {
        return match ($s->store) {
            'memory' => new MemoryStore(),
            'file' => new FileStore($stateDir . '/state'),
            'apcu' => ApcuStore::available() ? new ApcuStore() : new FileStore($stateDir . '/state'),
            default => ApcuStore::available() ? new ApcuStore() : new FileStore($stateDir . '/state'),
        };
    }
}
