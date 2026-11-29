<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Http\Middleware;

use Closure;
use Neo\Network\Http\Request;
use Neo\Network\Http\Response;

/**
 * Доступ в админку: вошедший пользователь с ролью администратора (auth.authorization.admin_role).
 * Гостя браузера отправляет на страницу входа, JSON-клиент получает 401.
 */
final class AdminAccess
{
    public static function allowed(mixed $user): bool
    {
        if ($user === null || !method_exists($user, 'hasRole')) {
            return false;
        }

        $roles = array_filter([
            (string) config('auth.authorization.admin_role', 'admin'),
            (string) config('auth.authorization.super_admin_role', ''),
        ]);

        return $roles !== [] && $user->hasRole(implode('|', $roles));
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user(config('admin.guard'));

        if ($user === null) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect('/' . trim((string) config('admin.url', 'admin'), '/') . '/login');
        }

        if (!self::allowed($user)) {
            return $request->expectsJson() ? response()->json(['message' => 'Forbidden.'], 403) : response('Forbidden', 403);
        }

        return $next($request);
    }
}
