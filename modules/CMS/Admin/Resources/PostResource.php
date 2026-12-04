<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Aside;
use Modules\Admin\Fields\DateTime;
use Modules\Admin\Fields\ID;
use Modules\Admin\Fields\Image;
use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Select;
use Modules\Admin\Fields\Tab;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\Fields\Wysiwyg;
use Modules\Admin\Resource;
use Modules\Admin\ResourceRequest;
use Modules\CMS\Admin\Concerns\SeoAware;
use Modules\CMS\Admin\Fields\Permalink;
use Modules\CMS\Admin\Fields\ActionButtons;
use Modules\CMS\Admin\Fields\DocPreview;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Services\Authors;
use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\Revisions;
use Modules\CMS\Services\Taxonomies;
use Modules\CMS\Support\DocRenderer;
use Modules\CMS\Support\Slugger;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Записи. Три вкладки: «Редактирование», «SEO» (оценка на лету в сайдбаре) и «Предпросмотр» (сайдбар скрыт).
 * Кнопки «Сохранить черновик» и «Опубликовать» ставят статус; «Запланирована» выбирается датой публикации в будущем.
 * Роль без права post.update, но с seo.edit видит форму из одной вкладки SEO.
 */
class PostResource extends Resource
{
    use SeoAware;

    public static ?string $model = Post::class;
    public static ?string $slug = 'posts';
    public static int $order = 10;

    /** Префикс адреса записи: /post/{slug}. */
    public const PREFIX = 'post';

    /** @var array<string, list<int|string>> накопленные термины формы: category => ids, tag => names */
    private array $termBuffer = [];

    public function fields(ResourceRequest $request): array
    {
        if ($this->seoOnly()) {
            return [
                ID::make()->sortable(),
                Text::make('cms::cms.post.title', 'title')->hideFromForm(),
                $this->seoTab(),
            ];
        }

        $taxonomies = new Taxonomies();
        $record = $request->record();
        $statuses = [];

        foreach (Post::STATUSES as $status) {
            $statuses[$status] = (string) __('cms::cms.status.' . $status);
        }

        return [
            ID::make()->sortable(),

            # Заголовок и адрес сверху, над вкладками, как в WordPress.
            Text::make('cms::cms.post.title', 'title')->rules('required', 'string', 'max:255'),
            Permalink::make('cms::cms.permalink.label', 'slug')->prefix('/' . self::PREFIX . '/')->from('title')
                ->rules('nullable', 'string', 'max:180', $this->slugRule($record))
                ->hideFromIndex(),

            Tab::make('cms::cms.post.tab_edit', [
                Textarea::make('cms::cms.post.excerpt', 'excerpt')->rows(3)->rules('nullable', 'string', 'max:500')->hideFromIndex(),

                Wysiwyg::make('cms::cms.post.description', 'description'),

                Panel::make('cms::cms.post.taxonomy', [
                    Select::make('cms::cms.post.categories', 'categories')->options($taxonomies->options(Taxonomy::CATEGORY))->multiple()
                        ->rules('nullable')->hideFromIndex()
                        ->loadUsing(static fn (Model $post): array => $taxonomies->idsFor($post, Taxonomy::CATEGORY))
                        ->saveUsing(function (Model $post, mixed $value): void {
                            $this->termBuffer[Taxonomy::CATEGORY] = array_values(array_map('intval', (array) $value));
                        }),
                    Select::make('cms::cms.post.tags', 'tags')->tags($this->tagSuggestions($taxonomies), false)
                        ->rules('nullable')->hideFromIndex()
                        ->loadUsing(static fn (Model $post): array => $taxonomies->namesFor($post, Taxonomy::TAG))
                        ->saveUsing(function (Model $post, mixed $value): void {
                            $this->termBuffer[Taxonomy::TAG] = array_values(array_map('strval', (array) $value));
                        }),
                ]),
            ]),

            $this->seoTab('title', 'excerpt', '/' . self::PREFIX . '/', $record === null ? null : ($record->getFirstMediaUrl('cover') ?: null)),

            Tab::make('cms::cms.post.tab_preview', [
                DocPreview::make('cms::cms.post.tab_preview', 'preview')->fields('title', 'description'),
            ]),

            # Боковая колонка: публикация с кнопками и обложка.
            Aside::make('cms::cms.post.publication', [
                Select::make('cms::cms.post.status', 'status')->options($statuses)->rules('required'),
                DateTime::make('cms::cms.post.published_at', 'published_at')->rules('nullable', 'date')
                    ->help('cms::cms.post.published_at_help'),
                ActionButtons::make('', 'publish_actions')->buttons($this->formActions($record, $record === null ? 'create' : 'edit')),
            ]),
            Aside::make('cms::cms.post.cover', [
                Image::make('', 'cover')->media('cover', 'thumb')->maxKb(4096)->help('cms::cms.post.cover_help'),
            ]),
        ];
    }

    /** Кнопки публикации (в панели сайдбара): «Черновик» и «Опубликовать» (у опубликованной записи «Обновить»). */
    public function formActions(?Model $record, string $mode): array
    {
        if ($this->seoOnly()) {
            return [];   // роли «только SEO» нужна обычная кнопка «Сохранить» в шапке
        }

        $published = $record !== null && $record->getAttribute('status') === Post::PUBLISHED;

        return [
            ['label' => 'cms::cms.post.save_draft', 'value' => 'draft', 'icon' => 'fa-regular fa-file-lines'],
            [
                'label' => $published ? 'cms::cms.post.update' : 'cms::cms.post.publish',
                'value' => 'publish',
                'icon' => $published ? 'fa-solid fa-rotate' : 'fa-solid fa-paper-plane',
                'primary' => true,
            ],
        ];
    }

    /** Кнопки живут в панели «Публикация», в шапке остаётся «Назад». */
    public function actionsInSidebar(): bool
    {
        return !$this->seoOnly();
    }

    /** Сайдбар записи: SEO-оценка (на вкладке SEO), сведения, приватная ссылка и история изменений. */
    public function sidebar(?Model $record, string $mode): ?string
    {
        $permalink = $record === null ? null : (new PermalinkManager())->current($record);
        $authors = $record === null ? [] : Authors::emails(array_filter([(int) $record->getAttribute('created_by')]));

        return $this->seoScoreCard(
            $record,
            (string) ($record?->getAttribute('title') ?? ''),
            (string) ($record?->getAttribute('slug') ?? ''),
            DocRenderer::wordCount($record?->getAttribute('description')),
            $this->seoOnly() ? 0 : 1,
        ) . (string) view('cms::Admin.PostSidebar', [
            'updatedAt' => $record?->getAttribute('updated_at'),
            'author' => $authors[(int) ($record?->getAttribute('created_by') ?? 0)] ?? null,
            'permalink' => $permalink === null ? null : PermalinkManager::url($permalink->path),
            'history' => $record === null ? [] : $this->history($record),
            'shareUrl' => $record === null ? null : '/' . trim((string) config('admin.url', 'admin'), '/') . '/cms/posts/' . $record->getKey() . '/share',
        ]);
    }

    /**
     * Последние ревизии для сайдбара: кто, когда и что именно изменилось (названия полей).
     *
     * @return list<array{who: string, when: string, text: string}>
     */
    private function history(Model $record): array
    {
        $revisions = (new Revisions())->latest($record, 8);
        $authors = Authors::emails(array_values(array_filter(array_map(static fn ($r): int => (int) $r->userId, $revisions))));
        $out = [];

        foreach ($revisions as $revision) {
            $fields = array_map(static function (string $field): string {
                $key = 'cms::cms.fields.' . $field;
                $label = (string) __($key);

                return $label === $key ? $field : $label;
            }, array_keys($revision->changed()));

            $out[] = [
                'who' => $authors[(int) $revision->userId] ?? (string) __('cms::cms.revisions.system'),
                'when' => (string) $revision->createdAt,
                'text' => $revision->action === 'created' && $fields === []
                    ? (string) __('cms::cms.revisions.created')
                    : ($revision->action === 'created' ? (string) __('cms::cms.revisions.created') . ': ' : '') . implode(', ', $fields),
            ];
        }

        return $out;
    }

    /** Роль «только SEO»: может править мета-теги, но не сам текст. */
    private function seoOnly(): bool
    {
        try {
            $viewer = request()->user((string) config('admin.guard', 'web'));
        } catch (\Throwable) {
            return false;
        }

        return $viewer !== null && !$viewer->hasPermissionTo('post.update') && !$viewer->hasPermissionTo('post.create') && $viewer->hasPermissionTo('seo.edit');
    }

    /**
     * Статус и дата публикации; адрес из заголовка, если не задан.
     * Статус ставят кнопки формы: «Сохранить черновик» → draft, «Опубликовать» → published (или scheduled, если дата в будущем).
     */
    public function filling(Request $request, ?Model $record, array $assign): array
    {
        $this->termBuffer = [];
        $this->seoBuffer = [];

        if ($assign === []) {
            return $assign;   // форма только с вкладкой SEO: колонки записи не трогаем
        }

        $manager = new PermalinkManager();
        $slug = strtolower(trim((string) ($assign['slug'] ?? '')));

        $assign['slug'] = $slug !== '' ? $slug : $manager->unique(self::PREFIX, Slugger::slug((string) ($assign['title'] ?? '')), $record);

        $action = (string) $request->input('_action', '');
        $status = (string) ($assign['status'] ?? Post::DRAFT);
        $at = trim((string) ($assign['published_at'] ?? ''));

        if ($action === 'draft') {
            $status = Post::DRAFT;
        } elseif ($action === 'publish') {
            $at = $at !== '' ? $at : date('Y-m-d H:i:s');
            $status = strtotime($at) > time() ? Post::SCHEDULED : Post::PUBLISHED;
        } elseif (in_array($status, [Post::PUBLISHED, Post::SCHEDULED], true) && $at === '') {
            $at = date('Y-m-d H:i:s');
        }

        $assign['status'] = $status;
        $assign['published_at'] = $at === '' ? null : $at;

        return $assign;
    }

    /**
     * После записи: закрепляем пермалинк (старый адрес остаётся и отвечает 308), привязываем термины,
     * пишем SEO и дописываем всё это в ревизию.
     */
    public function afterSave(Request $request, Model $model, bool $creating, string $action): mixed
    {
        (new PermalinkManager())->assign($model, self::PREFIX, (string) $model->getAttribute('slug'));

        $taxonomies = new Taxonomies();
        $changes = [];

        if (isset($this->termBuffer[Taxonomy::CATEGORY])) {
            $diff = $taxonomies->sync($model, Taxonomy::CATEGORY, $this->termBuffer[Taxonomy::CATEGORY]);
            $diff !== null && $changes['categories'] = $diff;
        }

        if (isset($this->termBuffer[Taxonomy::TAG])) {
            $diff = $taxonomies->sync($model, Taxonomy::TAG, $taxonomies->tagIds($this->termBuffer[Taxonomy::TAG], $this->userId($request)));
            $diff !== null && $changes['tags'] = $diff;
        }

        $this->termBuffer = [];
        $changes += $this->flushSeo($model);

        (new Revisions())->append($model, $changes, $this->userId($request));

        return null;
    }

    /** Совпадение адреса с чужим пермалинком: ошибка в форме, а не молчаливая подмена. */
    private function slugRule(?Model $record): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
            $slug = strtolower(trim((string) $value));

            if ($slug === '') {
                return;
            }

            if (!Slugger::isValid($slug)) {
                $fail((string) __('cms::cms.permalink.invalid'));
            } elseif ((new PermalinkManager())->isTaken(self::PREFIX, $slug, $record)) {
                $fail((string) __('cms::cms.permalink.taken'));
            }
        };
    }

    /** @return array<string, string> существующие метки для подсказок */
    private function tagSuggestions(Taxonomies $taxonomies): array
    {
        $names = array_values($taxonomies->options(Taxonomy::TAG));

        return array_combine($names, $names) ?: [];
    }

    private function userId(Request $request): ?int
    {
        $user = $request->user((string) config('admin.guard', 'web'));

        return $user === null ? null : (int) $user->getKey();
    }
}
