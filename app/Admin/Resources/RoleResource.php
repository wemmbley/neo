<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use Neo\Presentation\Admin\Fields\ID;
use Neo\Presentation\Admin\Fields\Text;
use Neo\Presentation\Admin\Resource;
use Neo\Presentation\Admin\ResourceRequest;
use Neo\Security\Authorization\Role\Role;

class RoleResource extends Resource
{
    public static ?string $model = Role::class;

    public static ?string $label = 'Роль';
    public static ?string $pluralLabel = 'Роли';

    public static string $icon = 'fa-solid fa-shield-halved';
    public static ?string $group = 'Пользователи';

    public static int $order = 20;

    public static bool $softDeletes = false;

    public function fields(ResourceRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('Название', 'name')
                ->rules('required', 'string', 'max:255'),

            Text::make('Guard', 'guard_name')
                ->rules('required', 'string', 'max:255')
                ->default('web')
                ->help('Охранник, к которому относится роль.'),
        ];
    }
}