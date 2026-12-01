<?php

declare(strict_types=1);

namespace App\Database\Seeders;

use App\Database\Models\User;
use Neo\Information\Persistence\Database\Seeding\Seeder;

/** Тестовые пользователи из фабрики. Не идемпотентен: каждый запуск добавляет ещё 10. */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::factory(10)->create();
    }
}
