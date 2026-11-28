<?php

declare(strict_types=1);

namespace Neo\Foundation\Kernel;

use Closure;

/**
 * Сервис-провайдер: место, где пакет или часть приложения
 * настраивает себя.
 *
 * Сначала у всех провайдеров вызывается register()
 * (только привязки в контейнере, без обращения
 * к чужим сервисам), затем у всех boot() (здесь уже
 * можно пользоваться любыми сервисами).
 */
abstract class ServiceProvider
{
    #
    # Загружаем специфические методы доступные только в рамках Neo.
    #
    use NeoServiceProviderTrait;

    public function __construct(protected Kernel $kernel) {}

    #
    # Область биндинга привязок в контейнере.
    #
    public function register(): void {}

    #
    # Запускается после регистрации всех провайдеров.
    # Нужен для конфигурации подгружаемых сервисов.
    #
    public function boot(): void {}

    #
    # Алиасы на Kernel и контейнер: в провайдере можно писать
    # $this->singleton(...), а не $this->kernel->singleton(...).
    #

    /**
     * @param array<string, mixed> $parameters
     */
    protected function make(string $abstract, array $parameters = []): mixed
    {
        return $this->kernel->make($abstract, $parameters);
    }

    protected function has(string $abstract): bool
    {
        return $this->kernel->has($abstract);
    }

    protected function bind(string $abstract, Closure|string|null $concrete = null, bool $shared = false): static
    {
        $this->kernel->bind($abstract, $concrete, $shared);

        return $this;
    }

    protected function singleton(string $abstract, Closure|string|null $concrete = null): static
    {
        $this->kernel->singleton($abstract, $concrete);

        return $this;
    }

    protected function instance(string $abstract, mixed $instance): mixed
    {
        return $this->kernel->instance($abstract, $instance);
    }

    protected function container(): ServiceContainer
    {
        return $this->kernel->getContainer();
    }

    protected function basePath(string $path = ''): string
    {
        return $this->kernel->basePath($path);
    }

    protected function configPath(string $path = ''): string
    {
        return $this->kernel->configPath($path);
    }

    /**
     * @return list<mixed>
     */
    protected function resources(string $type): array
    {
        return $this->kernel->resources($type);
    }
}
