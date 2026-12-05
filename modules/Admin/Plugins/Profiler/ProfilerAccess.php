<?php

declare(strict_types=1);

namespace Modules\Admin\Plugins\Profiler;

use Neo\Diagnostic\Profiler\Profiler;

/**
 * Страница «Профилировщик» и пункт меню видны и работает, только если профилировщик включён (APP_PROFILER)
 * и пользователь root или admin (auth.authorization.super_admin_role / admin_role).
 */
final class ProfilerAccess
{
    public static function enabled(): bool
    {
        return Profiler::instance()->enabled();
    }

    public static function allows(mixed $user): bool
    {
        if (!self::enabled() || $user === null || !method_exists($user, 'hasRole')) {
            return false;
        }

        $roles = array_values(array_filter([
            (string) config('auth.authorization.super_admin_role', 'root'),
            (string) config('auth.authorization.admin_role', 'admin'),
        ]));

        return $roles !== [] && (bool) $user->hasRole(implode('|', $roles));
    }
}
