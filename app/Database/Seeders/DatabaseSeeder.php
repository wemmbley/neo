<?php

namespace App\Database\Seeders;

use App\Database\Models\User;
use Neo\Information\Persistence\Database\Seeding\Seeder;
use Neo\Security\Crypt\Crypt;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        kernel(RolesAndPermissionsSeeder::class)->run();

        $user = User::query()->withTrashed()->where('email', 'admin@admin.com')->first() ?? new User();

        $user->forceFill([
            'email' => 'admin@admin.com',
            'password' => Crypt::hash('admin'),
            'email_verified_at' => date('Y-m-d H:i:s'),
        ])->save();

        $user->trashed() && $user->restore();

        $user->assignRole('root');

        User::factory(10)->create();

        # Базовое содержимое сайта: рубрики, метки, 25 записей с комментариями, страница «О нас», главное меню.
        # Только при подключённом провайдере CMS: одного class_exists мало, автозагрузчик находит CmsDemoSeeder
        # и при закомментированном провайдере (config('cms.enabled') тогда null), а таблиц CMS в БД ещё нет.
        if ((bool) config('cms.enabled', false)) {
            class_exists(\Modules\CMS\Database\Seeders\CmsDemoSeeder::class) && kernel(\Modules\CMS\Database\Seeders\CmsDemoSeeder::class)->run();
        }
    }
}