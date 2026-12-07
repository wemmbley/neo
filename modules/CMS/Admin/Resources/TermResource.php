<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Aside;
use Modules\Admin\Fields\ID;
use Modules\Admin\Fields\Image;
use Modules\Admin\Fields\Select;
use Modules\Admin\Fields\Tab;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\Resource;
use Modules\Admin\ResourceRequest;
use Modules\CMS\Admin\Concerns\SeoAware;
use Modules\CMS\Admin\Concerns\Translatable;
use Modules\CMS\Admin\Fields\ActionButtons;
use Modules\CMS\Admin\Fields\Permalink;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Models\Term;
use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\Taxonomies;
use Modules\CMS\Support\Slugger;
use Neo\Information\Persistence\ORM\Builder;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Основа для категорий и меток: одна таблица terms, вид задаёт taxonomy(). Свойства: уникальный адрес, описание,
 * SEO-метаданные, изображение. Категории иерархичны (родитель), метки плоские.
 */
abstract class TermResource extends Resource
{
    use SeoAware;
    use Translatable;

    public static ?string $model = Term::class;

    /** Вид таксономии: Taxonomy::CATEGORY | Taxonomy::TAG. */
    abstract protected static function taxonomy(): string;

    /** Префикс адреса: /category/{slug}, /tag/{slug}. */
    abstract protected static function prefix(): string;

    public static bool $openOnSite = true;

    /** «Просмотр»: страница рубрики или метки на сайте (/category/slug, /tag/slug). */
    public function siteUrl(Model $record): ?string
    {
        return '/' . static::prefix() . '/' . $record->getAttribute('slug');
    }

    /** Только термины своей таксономии. */
    public static function query(bool $trashed = false): Builder
    {
        return parent::query($trashed)->where('taxonomy_id', (int) Taxonomy::ensure(static::taxonomy())->getKey());
    }

    public function fields(ResourceRequest $request): array
    {
        $hierarchical = static::taxonomy() === Taxonomy::CATEGORY;
        $record = $request->record();

        $content = [];

        if ($hierarchical) {
            $content[] = Select::make('cms::cms.term.parent', 'parent_id')
                ->options((new Taxonomies())->options(Taxonomy::CATEGORY, $record === null ? null : (int) $record->getKey()))
                ->rules('nullable')->hideFromIndex();
        }

        $content[] = Textarea::make('cms::cms.term.description', 'description')->rows(4)->rules('nullable', 'string', 'max:2000')->hideFromIndex();

        return [
            ID::make()->sortable(),

            # Название и адрес сверху, над вкладками, как в WordPress.
            Text::make('cms::cms.term.name', 'name')->rules('required', 'string', 'max:255'),
            Permalink::make('cms::cms.permalink.label', 'slug')->prefix('/' . static::prefix() . '/')->from('name')
                ->rules('nullable', 'string', 'max:180', $this->slugRule($record))->hideFromIndex(),

            Tab::make('cms::cms.post.tab_edit', $content),
            $this->seoTab('name', 'description', '/' . static::prefix() . '/', $record === null ? null : ($record->getFirstMediaUrl('image') ?: null)),
            ...$this->translationTabs(),

            Aside::make('admin::ui.common.save', [
                ActionButtons::make('', 'term_actions')->buttons($this->formActions($record, $record === null ? 'create' : 'edit')),
            ]),
            Aside::make('cms::cms.term.image', [
                Image::make('', 'image')->media('image', 'thumb')->maxKb(4096),
            ]),
        ];
    }

    /** Переводимые поля рубрики и метки: название и описание. */
    protected function translatable(): array
    {
        return [
            'name' => ['type' => 'text', 'label' => 'cms::cms.term.name'],
            'description' => ['type' => 'textarea', 'label' => 'cms::cms.term.description', 'max' => 2000],
        ];
    }

    /** Кнопка «Сохранить» живёт в панели сайдбара, в шапке остаётся «Назад». */
    public function formActions(?Model $record, string $mode): array
    {
        return [['label' => 'admin::ui.common.save', 'value' => 'save', 'icon' => 'fa-solid fa-floppy-disk', 'primary' => true]];
    }

    public function actionsInSidebar(): bool
    {
        return true;
    }

    /** Сайдбар термина: SEO-оценка на вкладке SEO (название вместо заголовка, текста нет). */
    public function sidebar(?Model $record, string $mode): ?string
    {
        return $this->seoScoreCard($record, (string) ($record?->getAttribute('name') ?? ''), (string) ($record?->getAttribute('slug') ?? ''), 0, 1, ['content']);
    }

    /** Вид таксономии, адрес из названия, автор; родитель не может быть самим собой или своим потомком. */
    public function filling(Request $request, ?Model $record, array $assign): array
    {
        $this->seoBuffer = [];
        $this->resetTranslations();

        if ($assign === []) {
            return $assign;
        }

        $slug = strtolower(trim((string) ($assign['slug'] ?? '')));
        $assign['slug'] = $slug !== '' ? $slug : (new PermalinkManager())->unique(static::prefix(), Slugger::slug((string) ($assign['name'] ?? '')), $record);
        $assign['taxonomy_id'] = (int) Taxonomy::ensure(static::taxonomy())->getKey();

        $user = $request->user((config('admin.guard') ?: null));
        $user !== null && $assign['updated_by'] = (int) $user->getKey();
        $user !== null && $record === null && $assign['created_by'] = (int) $user->getKey();

        if (static::taxonomy() === Taxonomy::CATEGORY) {
            $parent = ($assign['parent_id'] ?? null) === null || $assign['parent_id'] === '' ? null : (int) $assign['parent_id'];
            $assign['parent_id'] = $record !== null && $parent !== null && $this->isSelfOrDescendant($parent, (int) $record->getKey()) ? null : $parent;
        }

        return $assign;
    }

    public function afterSave(Request $request, Model $model, bool $creating, string $action): mixed
    {
        (new PermalinkManager())->assign($model, static::prefix(), (string) $model->getAttribute('slug'));
        $this->flushSeo($model);
        $this->flushTranslations($model);

        return null;
    }

    private function slugRule(?Model $record): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
            $slug = strtolower(trim((string) $value));

            if ($slug === '') {
                return;
            }

            if (!Slugger::isValid($slug)) {
                $fail((string) __('cms::cms.permalink.invalid'));
            } elseif ((new PermalinkManager())->isTaken(static::prefix(), $slug, $record)) {
                $fail((string) __('cms::cms.permalink.taken'));
            }
        };
    }

    /** Совпадает ли $candidate с $termId или лежит ниже него в дереве (иначе в дереве появится цикл). */
    private function isSelfOrDescendant(int $candidate, int $termId): bool
    {
        for ($guard = 0; $candidate !== 0 && $guard < 50; $guard++) {
            if ($candidate === $termId) {
                return true;
            }

            $parent = Term::query()->where('id', $candidate)->first();
            $candidate = (int) ($parent?->parentId ?? 0);
        }

        return false;
    }
}
