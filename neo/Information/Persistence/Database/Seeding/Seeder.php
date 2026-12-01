<?php

declare(strict_types=1);

namespace Neo\Information\Persistence\Database\Seeding;

use InvalidArgumentException;

/**
 * Базовый сидер. `call()` запускает вложенные сидеры через контейнер, как в Laravel:
 *
 *     public function run(): void
 *     {
 *         $this->call([
 *             RolesAndPermissionsSeeder::class,
 *             AdminUserSeeder::class,
 *         ]);
 *     }
 */
abstract class Seeder
{
    /** @var array<class-string<Seeder>, true> уже выполненные через callOnce() в этом процессе */
    private static array $called = [];

    abstract public function run(): void;

    /** @param class-string<Seeder>|list<class-string<Seeder>> $classes */
    public function call(string|array $classes): static
    {
        foreach ((array) $classes as $class) {
            $this->resolve($class)->run();
        }

        return $this;
    }

    /** Как call(), но сидер, уже выполненный в этом процессе, второй раз не запускается. */
    public function callOnce(string|array $classes): static
    {
        foreach ((array) $classes as $class) {
            if (isset(self::$called[$class])) {
                continue;
            }

            self::$called[$class] = true;
            $this->resolve($class)->run();
        }

        return $this;
    }

    /** @param class-string<Seeder> $class */
    private function resolve(string $class): self
    {
        if (!class_exists($class) || !is_subclass_of($class, self::class)) {
            throw new InvalidArgumentException("Сидер [{$class}] не найден или не наследует " . self::class . '.');
        }

        /** @var Seeder */
        return function_exists('kernel') ? kernel($class) : new $class();
    }
}
