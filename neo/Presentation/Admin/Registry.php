<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin;

use ReflectionClass;

/**
 * Реестр ресурсов админки: сканирует `admin.path` (app/Admin/*Resource.php).
 * Живёт один на процесс; ресурсы описывают только метаданные, состояния запроса в нём нет.
 */
final class Registry
{
    /** @var array<string, class-string<Resource>>|null slug => класс */
    private ?array $resources = null;

    /** @return array<string, class-string<Resource>> */
    public function resources(): array
    {
        if ($this->resources !== null) {
            return $this->resources;
        }

        $dir = (string) config('admin.path');
        $namespace = rtrim((string) config('admin.namespace'), '\\');
        $found = [];

        foreach (glob(rtrim($dir, '/\\') . '/*Resource.php') ?: [] as $file) {
            $class = $namespace . '\\' . basename($file, '.php');

            if (!class_exists($class) || !is_subclass_of($class, Resource::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $found[$class::slug()] = $class;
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
