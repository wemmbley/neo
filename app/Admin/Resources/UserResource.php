<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use App\Database\Models\User;
use Neo\Presentation\Admin\Fields\DateTime;
use Neo\Presentation\Admin\Fields\ID;
use Neo\Presentation\Admin\Fields\Panel;
use Neo\Presentation\Admin\Fields\Password;
use Neo\Presentation\Admin\Fields\Text;
use Neo\Presentation\Admin\Resource;
use Neo\Presentation\Admin\ResourceRequest;
use Neo\Presentation\Admin\Rule;

/** Пользователи. Удаление мягкое (корзина), права берутся из App\Policies\UserPolicy. */
class UserResource extends Resource
{
    public static ?string $model = User::class;
    public static ?string $label = 'Пользователь';
    public static ?string $pluralLabel = 'Пользователи';
    public static string $icon = 'fa-solid fa-users';
    public static ?string $group = 'Пользователи';

    public function fields(ResourceRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Panel::make('Учётная запись', [
                Text::make('Email')->type('email')
                    ->rules('required', 'email', 'max:255', Rule::unique(User::class, 'email', $request->id())),

                Password::make('Пароль', 'password')
                    ->creationRules('required', 'min:8')
                    ->updateRules('nullable', 'min:8')
                    ->help('При редактировании оставьте пустым, чтобы не менять.'),
            ]),

            DateTime::make('Подтверждён', 'email_verified_at')->hideFromForm(),
            DateTime::make('Создан', 'created_at')->hideFromForm(),
        ];
    }
}
