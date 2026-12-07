<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Boolean;
use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Select;
use Modules\Admin\ResourceRequest;
use Modules\CMS\Services\Locales;

/**
 * Языки сайта: язык по умолчанию (мастер-язык, адреса без префикса) и языки на вывод. Для каждого включённого языка
 * в формах записей, страниц и рубрик появляется вкладка с флагом, а на сайте адреса /код/….
 * Каталог языков: config cms.locales.catalog.
 */
class LocaleSettingsResource extends SettingsResource
{
    public static ?string $slug = 'locale-settings';
    public static int $order = 92;

    protected function group(): string
    {
        return 'locales';
    }

    public function fields(ResourceRequest $request): array
    {
        $names = [];

        foreach (Locales::catalog() as $code => $info) {
            $names[$code] = $info['name'] . ' (' . $code . ')';
        }

        return [
            Panel::make('cms::cms.locale.general', [
                Select::make('cms::cms.locale.default', 'default')->options($names)->default((string) config('cms.default_locale', 'ru'))
                    ->rules('required')->help('cms::cms.locale.default_help'),
                Select::make('cms::cms.locale.enabled', 'enabled')->options($names)->multiple()->rules('nullable')
                    ->help('cms::cms.locale.enabled_help'),
            ]),
            Panel::make('cms::cms.locale.options', [
                Boolean::make('cms::cms.locale.hide_untranslated', 'hide_untranslated')->switch()->help('cms::cms.locale.hide_untranslated_help'),
            ]),
        ];
    }
}
