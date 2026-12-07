<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Boolean;
use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\ResourceRequest;

/**
 * SEO сайта на одной странице: индексация (noindex, robots.txt), состав sitemap.xml, Open Graph и Schema.org организации.
 * SEO отдельной записи, страницы или рубрики живёт во вкладке «SEO» самой сущности.
 * В шаблонах: cms_setting('seo.org_name').
 */
class SeoSettingsResource extends SettingsResource
{
    public static ?string $slug = 'seo-settings';
    public static int $order = 93;

    protected function group(): string
    {
        return 'seo';
    }

    public function fields(ResourceRequest $request): array
    {
        return [
            Panel::make('cms::cms.seo_settings.indexing', [
                Boolean::make('cms::cms.seo_settings.noindex_site', 'noindex_site')->switch()->help('cms::cms.seo_settings.noindex_site_help'),
                Textarea::make('cms::cms.seo_settings.robots_extra', 'robots_extra')->rows(4)->rules('nullable', 'string', 'max:2000')
                    ->help('cms::cms.seo_settings.robots_extra_help'),
            ]),
            Panel::make('cms::cms.seo_settings.sitemap', [
                Boolean::make('cms::cms.seo_settings.sitemap_posts', 'sitemap_posts')->switch(),
                Boolean::make('cms::cms.seo_settings.sitemap_pages', 'sitemap_pages')->switch(),
                Boolean::make('cms::cms.seo_settings.sitemap_terms', 'sitemap_terms')->switch(),
            ]),
            Panel::make('cms::cms.seo_settings.social', [
                Text::make('cms::cms.seo_settings.default_og_image', 'default_og_image')->rules('nullable', 'string', 'max:500')
                    ->help('cms::cms.seo_settings.default_og_image_help'),
                Text::make('cms::cms.seo_settings.twitter_site', 'twitter_site')->rules('nullable', 'string', 'max:60')
                    ->help('cms::cms.seo_settings.twitter_site_help'),
            ]),
            Panel::make('cms::cms.seo_settings.schema', [
                Text::make('cms::cms.seo_settings.org_name', 'org_name')->rules('nullable', 'string', 'max:160')->help('cms::cms.seo_settings.org_name_help'),
                Text::make('cms::cms.seo_settings.org_logo', 'org_logo')->rules('nullable', 'string', 'max:500'),
                Textarea::make('cms::cms.seo_settings.org_same_as', 'org_same_as')->rows(3)->rules('nullable', 'string', 'max:1500')
                    ->help('cms::cms.seo_settings.org_same_as_help'),
            ]),
        ];
    }
}
