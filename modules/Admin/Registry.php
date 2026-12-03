<?php

declare(strict_types=1);

namespace Modules\Admin;

use ReflectionClass;

/**
 * Реестр ресурсов админки: сканирует `admin.path` (app/Admin/*Resource.php).
 * Живёт один на процесс; ресурсы описывают только метаданные, состояния запроса в нём нет.
 */
final class Registry
{
    /** @var array<string, class-string<Resource>>|null slug => класс */
    private ?array $resources = null;

    /** @var array<string, string> дополнительные источники: каталог => пространство имён (подключаются модулями) */
    private array $sources = [];

    /**
     * Подключает ещё одну папку с `*Resource.php`. Так модуль (например CMS) отдаёт админке свои ресурсы,
     * не зная ничего о приложении. Ресурсы приложения (`admin.path`) при совпадении slug сильнее.
     */
    public function addSource(string $directory, string $namespace): void
    {
        $this->sources[rtrim($directory, '/\\')] = rtrim($namespace, '\\');
        $this->resources = null;
    }

    /** @return array<string, class-string<Resource>> */
    public function resources(): array
    {
        if ($this->resources !== null) {
            return $this->resources;
        }

        $found = [];

        # Сначала модули, затем приложение: одноимённый ресурс приложения заменяет модульный.
        $app = rtrim((string) config('admin.path'), '/\\');
        $sources = $this->sources;
        unset($sources[$app]);
        $sources[$app] = rtrim((string) config('admin.namespace'), '\\');

        foreach ($sources as $dir => $namespace) {
            foreach (glob($dir . '/*Resource.php') ?: [] as $file) {
                $class = $namespace . '\\' . basename($file, '.php');

                if (!class_exists($class) || !is_subclass_of($class, Resource::class) || (new ReflectionClass($class))->isAbstract()) {
                    continue;
                }

                $found[$class::slug()] = $class;
            }
        }

        uasort($found, static fn (string $a, string $b): int => [$a::$order, $a::pluralLabel()] <=> [$b::$order, $b::pluralLabel()]);

        return $this->resources = $found;
    }

    /** @return class-string<Resource>|null */
    public function find(string $slug): ?string
    {
        return $this->resources()[$slug] ?? null;
    }

    /** @return class-string<Dashboard>|null */
    public function dashboard(): ?string
    {
        $class = config('admin.dashboard');

        return is_string($class) && class_exists($class) && is_subclass_of($class, Dashboard::class) ? $class : null;
    }
}
