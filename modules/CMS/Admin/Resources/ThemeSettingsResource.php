<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Select;
use Modules\Admin\ResourceRequest;
use Modules\CMS\Services\Themes;

/**
 * Внешний вид → Тема: выбор установленной темы (папка в src/UI/Themes). По умолчанию Minimalism.
 * Тема читается при запуске процесса: в долгоживущем сервере смена вступает в силу после перезапуска.
 */
class ThemeSettingsResource extends SettingsResource
{
    public static ?string $slug = 'theme-settings';
    public static int $order = 91;

    protected function group(): string
    {
        return 'theme';
    }

    public function fields(ResourceRequest $request): array
    {
        $options = [];

        foreach (Themes::installed() as $name) {
            $options[$name] = $name;
        }

        return [
            Panel::make('cms::cms.theme_settings.general', [
                Select::make('cms::cms.theme_settings.active', 'active')->options($options)->default(Themes::selected())
                    ->rules('required')->help('cms::cms.theme_settings.active_help'),
            ]),
        ];
    }
}
