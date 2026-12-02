<?php

namespace Neo\Information\Persistence\Storage\Transfers;

use Neo\Information\Transfer\Transfer;
use Neo\Information\Validator\Rule;

class StorageTransfer extends Transfer
{
    public string $default;

    public array $disks;

    public array $links = [];

    /** Запасной маршрут GET /{prefix}/{путь} (см. Storage/routes.php и config storage.route). */
    public array $route = [
        'enabled' => false,
        'prefix' => 'storage',
        'disk' => 'public',
    ];

    public function validateDefault(Rule $rule): Rule
    {
        return $rule
            ->required()
            ->string()
            ->min(1);
    }

    public function validateDisks(Rule $rule): Rule
    {
        return $rule
            ->required()
            ->associative()
            ->min(1)
            ->values(function (Rule $disk): Rule {
                return $disk->shape([
                    // driver и root проверяет StorageManager (DiskNotConfiguredException),
                    // у memory-диска root вообще нет
                    'driver?' => fn (Rule $rule) => $rule->string(),
                    'root?' => fn (Rule $rule) => $rule->string(),

                    'serve?' => fn (Rule $rule) => $rule->bool(),
                    'throw?' => fn (Rule $rule) => $rule->bool(),
                    'report?' => fn (Rule $rule) => $rule->bool(),
                    'url?' => fn (Rule $rule) => $rule->string(),
                    'visibility?' => fn (Rule $rule) => $rule->string(),
                ]);
            });
    }

    public function validateLinks(Rule $rule): Rule
    {
        return $rule
            ->array();
    }

    public function validateRoute(Rule $rule): Rule
    {
        return $rule
            ->associative()
            ->shape([
                'enabled?' => fn (Rule $rule) => $rule->bool(),
                'prefix?' => fn (Rule $rule) => $rule->string()->min(1),
                'disk?' => fn (Rule $rule) => $rule->string()->min(1),
            ]);
    }
}