<?php

declare(strict_types=1);

namespace App\Database\Seeders;

use App\Database\Models\User;
use Neo\Information\Persistence\Database\Seeding\Seeder;
use Neo\Security\Crypt\Crypt;

/**
 * Администратор admin@admin.com. Идемпотентен: существующий (в том числе удалённый мягко) обновляется.
 * Требует роли admin, поэтому запускается после RolesAndPermissionsSeeder.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $this->callOnce(RolesAndPermissionsSeeder::class);

        $user = User::query()->withTrashed()->where('email', 'admin@admin.com')->first() ?? new User();

        $user->forceFill([
            'email' => 'admin@admin.com',
            'password' => Crypt::hash('admin'),
            'email_verified_at' => date('Y-m-d H:i:s'),
        ])->save();

        $user->trashed() && $user->restore();

        $user->assignRole('admin');
    }
}
