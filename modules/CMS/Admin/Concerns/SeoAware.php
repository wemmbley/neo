<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Concerns;

use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Select;
use Modules\Admin\Fields\Tab;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\CMS\Services\SeoMetaStore;
use Neo\Information\Persistence\ORM\Model;

/**
 * Вкладка «SEO» для ресурса: поля читаются из seo_meta и пишутся туда же. Поля со своим сохранением формой в модель
 * не попадают: значения копятся в буфере, а ресурс сбрасывает его в afterSave() вызовом flushSeo().
 */
trait SeoAware
{
    /** @var array<string, string> */
    private array $seoBuffer = [];

    /** Вкладка SEO: заголовок, описание, canonical, robots, Open Graph. */
    protected function seoTab(): Tab
    {
        $store = new SeoMetaStore();
        $load = static fn (string $field): \Closure => static fn (Model $record): string => $store->load($record)[$field];
        $save = fn (string $field): \Closure => function (Model $record, mixed $value) use ($field): void {
            $this->seoBuffer[$field] = (string) $value;
        };

        return Tab::make('cms::cms.seo.tab', [
            Panel::make('cms::cms.seo.search', [
                Text::make('cms::cms.seo.title', 'seo_title')->rules('nullable', 'string', 'max:255')
                    ->help('cms::cms.seo.title_help')->loadUsing($load('seo_title'))->saveUsing($save('seo_title'))->hideFromIndex(),
                Textarea::make('cms::cms.seo.description', 'seo_description')->rows(3)->rules('nullable', 'string', 'max:500')
                    ->help('cms::cms.seo.description_help')->loadUsing($load('seo_description'))->saveUsing($save('seo_description'))->hideFromIndex(),
                Text::make('cms::cms.seo.canonical', 'seo_canonical')->type('url')->rules('nullable', 'url', 'max:255')
                    ->help('cms::cms.seo.canonical_help')->loadUsing($load('seo_canonical'))->saveUsing($save('seo_canonical'))->hideFromIndex(),
                Select::make('cms::cms.seo.robots', 'seo_robots')->rules('nullable')->options([
                    'index,follow' => 'index, follow',
                    'noindex,follow' => 'noindex, follow',
                    'index,nofollow' => 'index, nofollow',
                    'noindex,nofollow' => 'noindex, nofollow',
                ])->default('index,follow')->loadUsing($load('seo_robots'))->saveUsing($save('seo_robots'))->hideFromIndex(),
            ]),
            Panel::make('cms::cms.seo.social', [
                Text::make('cms::cms.seo.og_title', 'seo_og_title')->rules('nullable', 'string', 'max:255')
                    ->loadUsing($load('seo_og_title'))->saveUsing($save('seo_og_title'))->hideFromIndex(),
                Textarea::make('cms::cms.seo.og_description', 'seo_og_description')->rows(3)->rules('nullable', 'string', 'max:500')
                    ->loadUsing($load('seo_og_description'))->saveUsing($save('seo_og_description'))->hideFromIndex(),
            ]),
        ]);
    }

    /**
     * Записывает накопленные SEO-значения. Возвращает изменения для ревизии (с ключами seo_*).
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    protected function flushSeo(Model $record): array
    {
        $buffer = $this->seoBuffer;
        $this->seoBuffer = [];

        return $buffer === [] ? [] : (new SeoMetaStore())->save($record, $buffer);
    }
}
