<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Http;

use Neo\Network\Http\Request;
use Neo\Presentation\Admin\Admin;
use Neo\Presentation\Admin\Http\Middleware\AdminAccess;
use Neo\Presentation\Admin\Registry;

/** Страница входа админки. Блокировку по частоте даёт лимитер «admin-login» (см. routes.php). */
final class AuthController
{
    public function __construct(private readonly Registry $registry) {}

    public function form(Request $request): mixed
    {
        $admin = new Admin($request, $this->registry);

        if ($admin->user() !== null && AdminAccess::allowed($admin->user())) {
            return redirect($admin->url('dashboard'));
        }

        return view('admin::pages.login', [
            'admin' => $admin,
            'field' => (string) config('admin.login_field', 'email'),
            'error' => session('admin_login_error'),
            'old' => (string) session('admin_login_old', ''),
        ]);
    }

    public function login(Request $request): mixed
    {
        $admin = new Admin($request, $this->registry);
        $field = (string) config('admin.login_field', 'email');
        $guard = auth(config('admin.guard'));

        $login = trim((string) $request->input($field, ''));
        $password = (string) $request->input('password', '');

        $ok = $login !== '' && $password !== '' && $guard->attempt([$field => $login, 'password' => $password]);

        if ($ok && !AdminAccess::allowed($guard->user())) {
            $guard->logout();
            $ok = false;
            $message = 'У этой учётной записи нет доступа в админку.';
        }

        if (!$ok) {
            return redirect($admin->url('login'))
                ->with('admin_login_error', $message ?? 'Неверный логин или пароль.')
                ->with('admin_login_old', $login);
        }

        $request->session()->regenerate();

        return redirect($admin->url('dashboard'));
    }

    public function logout(Request $request): mixed
    {
        $admin = new Admin($request, $this->registry);

        auth(config('admin.guard'))->logout();
        $request->session()->invalidate();

        return redirect($admin->url('login'));
    }
}
