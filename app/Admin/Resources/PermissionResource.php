<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use Neo\Presentation\Admin\Fields\ID;
use Neo\Presentation\Admin\Fields\Text;
use Neo\Presentation\Admin\Resource;
use Neo\Presentation\Admin\ResourceRequest;
use Neo\Security\Authorization\Permission\Permission;

class PermissionResource extends Resource
{
    public static ?string $model = Permission::class;

    public static ?string $label = 'Право';
    public static ?string $pluralLabel = 'Права';

    public static string $icon = 'fa-solid fa-key';
    public static ?string $group = 'Пользователи';

    public static int $order = 30;

    public static bool $softDeletes = false;

    public function fields(ResourceRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('Название', 'name')
                ->rules('required', 'string', 'max:255')
                ->help('Например: user.update, role.delete, permission.create.'),

            Text::make('Guard', 'guard_name')
                ->rules('required', 'string', 'max:255')
                ->default('web')
                ->help('Охранник, к которому относится право.'),
        ];
    }
}