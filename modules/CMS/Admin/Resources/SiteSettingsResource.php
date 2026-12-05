<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\ResourceRequest;

/**
 * Настройки сайта. Базовый набор полей (название, слоган, контакты, подвал); под нужды сайта ресурс переопределяется
 * в app/Admin/CMS/Resources/SiteSettingsResource.php (унаследуйте этот класс и верните свои поля из fields()).
 * В шаблонах: cms_setting('site.site_name', 'запасное значение').
 */
class SiteSettingsResource extends SettingsResource
{
    public static ?string $slug = 'site-settings';
    public static int $order = 90;

    protected function group(): string
    {
        return 'site';
    }

    public function fields(ResourceRequest $request): array
    {
        return [
            Panel::make('cms::cms.site.general', [
                Text::make('cms::cms.site.site_name', 'site_name')->rules('nullable', 'string', 'max:120')->help('cms::cms.site.site_name_help'),
                Text::make('cms::cms.site.tagline', 'tagline')->rules('nullable', 'string', 'max:255'),
                Textarea::make('cms::cms.site.description', 'description')->rows(3)->rules('nullable', 'string', 'max:500')->help('cms::cms.site.description_help'),
            ]),
            Panel::make('cms::cms.site.contacts', [
                Text::make('cms::cms.site.contact_email', 'contact_email')->type('email')->rules('nullable', 'email', 'max:190'),
                Textarea::make('cms::cms.site.footer_text', 'footer_text')->rows(3)->rules('nullable', 'string', 'max:1000'),
            ]),
        ];
    }
}
