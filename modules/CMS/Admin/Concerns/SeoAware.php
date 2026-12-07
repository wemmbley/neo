<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Concerns;

use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Select;
use Modules\Admin\Fields\Tab;
use Modules\CMS\Admin\Fields\SeoPreview;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\CMS\Services\SeoMetaStore;
use Modules\CMS\Support\SeoScorer;
use Neo\Information\Persistence\ORM\Model;

/**
 * Вкладка «SEO» для ресурса: поля читаются из seo_meta и пишутся туда же. Поля со своим сохранением формой в модель
 * не попадают: значения копятся в буфере, а ресурс сбрасывает его в afterSave() вызовом flushSeo().
 */
trait SeoAware
{
    /** @var array<string, string> */
    private array $seoBuffer = [];

    /**
     * Вкладка SEO: заголовок, описание, canonical, robots, Open Graph; в панелях превью выдачи Google и карточки соцсетей.
     *
     * @param string  $titleField       поле с заголовком сущности (title / name)
     * @param string  $descriptionField поле с запасным описанием (excerpt / description)
     * @param string  $prefix           начало адреса для превью: «/post/»
     * @param ?string $image            URL изображения для карточки соцсетей
     */
    protected function seoTab(string $titleField = 'title', string $descriptionField = 'excerpt', string $prefix = '/post/', ?string $image = null): Tab
    {
        $store = new SeoMetaStore();
        $load = static fn (string $field): \Closure => static fn (Model $record): string => $store->load($record)[$field];
        $save = fn (string $field): \Closure => function (Model $record, mixed $value) use ($field): void {
            # Select отдаёт список выбранных значений: для одиночных полей берём первое (иначе в колонку попадало «Array»).
            $this->seoBuffer[$field] = trim((string) (is_array($value) ? ($value[0] ?? '') : $value));
        };

        return Tab::make('cms::cms.seo.tab', [
            Panel::make('cms::cms.seo.search', [
                SeoPreview::google($titleField, $descriptionField, $prefix),
                Text::make('cms::cms.seo.title', 'seo_title')->rules('nullable', 'string', 'max:255')
                    ->help('cms::cms.seo.title_help')->loadUsing($load('seo_title'))->saveUsing($save('seo_title'))->hideFromIndex(),
                Textarea::make('cms::cms.seo.description', 'seo_description')->rows(3)->rules('nullable', 'string', 'max:500')
                    ->help('cms::cms.seo.description_help')->loadUsing($load('seo_description'))->saveUsing($save('seo_description'))->hideFromIndex(),
                Text::make('cms::cms.seo.canonical', 'seo_canonical')->type('url')->rules('nullable', 'url', 'max:255')
                    ->help('cms::cms.seo.canonical_help')->loadUsing($load('seo_canonical'))->saveUsing($save('seo_canonical'))->hideFromIndex(),
                Select::make('cms::cms.seo.robots', 'seo_robots')->rules('nullable')->options([
                    'index,follow' => 'index, follow (' . __('cms::cms.seo.robots_help.index_follow') . ')',
                    'noindex,follow' => 'noindex, follow (' . __('cms::cms.seo.robots_help.noindex_follow') . ')',
                    'index,nofollow' => 'index, nofollow (' . __('cms::cms.seo.robots_help.index_nofollow') . ')',
                    'noindex,nofollow' => 'noindex, nofollow (' . __('cms::cms.seo.robots_help.noindex_nofollow') . ')',
                ])->default('index,follow')->loadUsing($load('seo_robots'))->saveUsing($save('seo_robots'))->hideFromIndex(),
            ]),
            Panel::make('cms::cms.seo.social', [
                SeoPreview::social($titleField, $descriptionField, $image),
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

    /**
     * Карточка «SEO-оценка» для сайдбара (видна на вкладке SEO). Начальные значения считает сервер, дальше полоса
     * пересчитывается в браузере при наборе.
     *
     * @param string $title заголовок сущности (title / name)
     * @param int    $words число слов в тексте
     * @param list<string> $skip проверки, которые к сущности не относятся (у термина: ['content'])
     */
    protected function seoScoreCard(?Model $record, string $title, string $slug, int $words, int $seoTabIndex, array $skip = []): string
    {
        $score = SeoScorer::score(($record === null ? [] : (new SeoMetaStore())->load($record)) + ['title' => $title, 'slug' => $slug, 'words' => $words], $skip);
        $rules = array_map(static fn (array $rule): array => $rule + [
            'label' => (string) __('cms::cms.seo.check.' . $rule['key']),
            'hint' => (string) __('cms::cms.seo.hint.' . $rule['key']),
        ], array_values(array_filter(SeoScorer::rules(), static fn (array $rule): bool => !in_array($rule['key'], $skip, true))));
        $byKey = array_column($rules, null, 'key');
        $colors = ['ok' => '#22c55e', 'warn' => '#f59e0b', 'fail' => '#ef4444'];

        return (string) view('cms::Admin.SeoScore', [
            'seoTabIndex' => $seoTabIndex,
            'score' => $score,
            'barColor' => ['bad' => '#ef4444', 'mid' => '#f59e0b', 'good' => '#22c55e'][$score['level']],
            'checks' => array_map(static fn (array $check): array => [
                'label' => $byKey[$check['key']]['label'],
                'hint' => $byKey[$check['key']]['hint'],
                'color' => $colors[$check['status']],
            ], $score['checks']),
            'rulesJson' => base64_encode((string) json_encode($rules, JSON_UNESCAPED_UNICODE)),
            'words' => $words,
        ]);
    }
}
