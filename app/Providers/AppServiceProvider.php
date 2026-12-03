<?php

declare(strict_types=1);

namespace App\Providers;

use App\Policies\PermissionPolicy;
use App\Policies\RolePolicy;
use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Security\Authorization\Permission\Permission;
use Neo\Security\Authorization\Role\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // $this->singleton(Foo::class, FooImpl::class);
    }

    public function boot(): void
    {
        # Модели ролей и прав живут в ядре, поэтому политики подключаются явно (по соглашению имён они не находятся).
        gate()->policy(Role::class, RolePolicy::class);
        gate()->policy(Permission::class, PermissionPolicy::class);
    }
}
