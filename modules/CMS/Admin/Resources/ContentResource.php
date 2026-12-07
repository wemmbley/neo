<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Aside;
use Modules\Admin\Fields\Boolean;
use Modules\Admin\Fields\DateTime;
use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Select;
use Modules\Admin\Resource;
use Modules\CMS\Admin\Concerns\SeoAware;
use Modules\CMS\Admin\Concerns\Translatable;
use Modules\CMS\Admin\Fields\ActionButtons;
use Modules\CMS\Models\Status;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Services\Authors;
use Modules\CMS\Services\CommentLocks;
use Modules\CMS\Services\Locales;
use Modules\CMS\Services\ContentHealer;
use Modules\CMS\Services\PreviewLinks;
use Modules\CMS\Services\PermalinkManager;
use Modules\CMS\Services\Revisions;
use Modules\CMS\Services\Taxonomies;
use Modules\CMS\Support\Slugger;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Общая часть записей и страниц: статусы и публикация (панель сайдбара с кнопками «Черновик» и «Опубликовать»),
 * адрес-пермалинк, категории и метки, SEO, ревизии, приватная ссылка. Наследник описывает свои поля и четыре
 * свойства: prefix(), perm(), mediaCollection(), shareSegment().
 *
 * Роль без права {perm}.update, но с seo.edit видит форму из одной вкладки SEO (seoOnly()).
 */
abstract class ContentResource extends Resource
{
    use SeoAware;
    use Translatable;

    /** @var array<string, list<int|string>> накопленные термины формы: category => ids, tag => names */
    protected array $termBuffer = [];

    /** Запрет комментариев из формы: null, если поле не менялось. */
    private ?bool $commentsLocked = null;

    /** Префикс адреса: «post» для записей, '' для страниц в корне сайта. */
    abstract protected function prefix(): string;

    /** Префикс прав: «post» или «page» (post.update, page.update ...). */
    abstract protected function perm(): string;

    /** Коллекция Media с главным изображением: cover или preview_image. */
    abstract protected function mediaCollection(): string;

    /** Сегмент адреса приватной ссылки: posts или pages. */
    abstract protected function shareSegment(): string;

    /** Число слов в тексте для SEO-оценки (у сущности без текста 0 и seoSkip() = ['content']). */
    protected function words(?Model $record): int
    {
        return 0;
    }

    /** @return list<string> проверки SEO-оценки, которые к сущности не относятся */
    protected function seoSkip(): array
    {
        return [];
    }

    /** @return list<string> адреса, которые занять нельзя (только для страниц в корне) */
    protected function reservedSlugs(): array
    {
        return [];
    }

    /** Адреса, занятые языковыми префиксами (/en, /uk): страницей с таким адресом пользоваться нельзя. */
    protected function localeSlugs(): array
    {
        return Locales::all();
    }

    /** Роль «только SEO»: может править мета-теги, но не сам текст. */
    protected function seoOnly(): bool
    {
        try {
            $viewer = request()->user((config('admin.guard') ?: null));
        } catch (\Throwable) {
            return false;
        }

        $perm = $this->perm();

        return $viewer !== null && !$viewer->hasPermissionTo($perm . '.update') && !$viewer->hasPermissionTo($perm . '.create') && $viewer->hasPermissionTo('seo.edit');
    }

    /** @return array<string, string> статус => подпись */
    protected function statusOptions(): array
    {
        $out = [];

        foreach (Status::ALL as $status) {
            $out[$status] = (string) __('cms::cms.status.' . $status);
        }

        return $out;
    }

    /** Панель «Рубрики и метки»: категории и метки с привязкой через termables. */
    protected function taxonomyPanel(): Panel
    {
        $taxonomies = new Taxonomies();
        $names = array_values($taxonomies->options(Taxonomy::TAG));

        return Panel::make('cms::cms.post.taxonomy', [
            Select::make('cms::cms.post.categories', 'categories')->options($taxonomies->options(Taxonomy::CATEGORY))->multiple()
                ->rules('nullable')->hideFromIndex()
                ->loadUsing(static fn (Model $entity): array => $taxonomies->idsFor($entity, Taxonomy::CATEGORY))
                ->saveUsing(function (Model $entity, mixed $value): void {
                    $this->termBuffer[Taxonomy::CATEGORY] = array_values(array_map('intval', (array) $value));
                }),
            Select::make('cms::cms.post.tags', 'tags')->tags(array_combine($names, $names) ?: [], false)
                ->rules('nullable')->hideFromIndex()
                ->loadUsing(static fn (Model $entity): array => $taxonomies->namesFor($entity, Taxonomy::TAG))
                ->saveUsing(function (Model $entity, mixed $value): void {
                    $this->termBuffer[Taxonomy::TAG] = array_values(array_map('strval', (array) $value));
                }),
        ]);
    }

    /**
     * Панели сайдбара: «Публикация» (статус, дата, кнопки) и изображение. Рисуются на тех же полях, что и тело формы.
     *
     * @return list<Aside>
     */
    protected function publicationAsides(?Model $record, \Modules\Admin\Fields\Field $image): array
    {
        return [
            Aside::make('cms::cms.post.publication', [
                Select::make('cms::cms.post.status', 'status')->options($this->statusOptions())->default(Status::PUBLISHED)->rules('required'),
                DateTime::make('cms::cms.post.published_at', 'published_at')->rules('nullable', 'date')
                    ->help('cms::cms.post.published_at_help'),
                ActionButtons::make('', 'publish_actions')->buttons($this->formActions($record, $record === null ? 'create' : 'edit')),
            ]),
            Aside::make('cms::cms.post.cover', [$image]),
            Aside::make('cms::cms.comment.discussion', [
                Boolean::make('cms::cms.comment.lock', 'comments_locked')->switch()->help('cms::cms.comment.lock_help')->hideFromIndex()
                    ->loadUsing(static fn (Model $entity): bool => (new CommentLocks())->isLocked($entity))
                    ->saveUsing(function (Model $entity, mixed $value): void {
                        $this->commentsLocked = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    }),
            ]),
        ];
    }

    /** Кнопки публикации (в панели сайдбара): «Черновик» и «Опубликовать» (у опубликованной «Обновить»). */
    public function formActions(?Model $record, string $mode): array
    {
        if ($this->seoOnly()) {
            return [];   // роли «только SEO» нужна обычная кнопка «Сохранить» в шапке
        }

        $published = $record !== null && $record->getAttribute('status') === Status::PUBLISHED;
        $buttons = [
            ['label' => 'cms::cms.post.save_draft', 'value' => 'draft', 'icon' => 'fa-regular fa-file-lines'],
            [
                'label' => $published ? 'cms::cms.post.update' : 'cms::cms.post.publish',
                'value' => 'publish',
                'icon' => $published ? 'fa-solid fa-rotate' : 'fa-solid fa-paper-plane',
                'primary' => true,
            ],
        ];

        # Опубликованную запись или страницу можно открыть на сайте прямо из формы (в новой вкладке).
        $url = $record === null ? null : $this->publicUrl($record);
        $url !== null && $buttons[] = ['label' => 'cms::cms.post.open', 'href' => $url, 'icon' => 'fa-solid fa-arrow-up-right-from-square'];

        return $buttons;
    }

    public static bool $openOnSite = true;

    /**
     * «Просмотр» в таблице: опубликованное открывается по пермалинку, остальное (черновик, запланированное) по свежей
     * приватной ссылке предпросмотра. Сущность без пермалинка достраивается (ContentHealer).
     */
    public function siteUrl(Model $record): ?string
    {
        ContentHealer::heal($record);
        $url = $this->publicUrl($record);

        if ($url !== null) {
            return $url;
        }

        $user = request()->user((config('admin.guard') ?: null));
        $link = (new PreviewLinks())->create($record, $user === null ? null : (int) $user->getKey());

        return PreviewLinks::url($link['token']);
    }

    /** Адрес сущности на сайте, если она сейчас видна посетителям (опубликована и дата наступила); иначе null. */
    protected function publicUrl(Model $record): ?string
    {
        if (!method_exists($record, 'isVisible') || !$record->isVisible()) {
            return null;
        }

        $permalink = (new PermalinkManager())->current($record);

        return $permalink === null ? null : PermalinkManager::url($permalink->path);
    }

    /** Кнопки живут в панели «Публикация», в шапке остаётся «Назад». */
    public function actionsInSidebar(): bool
    {
        return !$this->seoOnly();
    }

    /** Сайдбар: SEO-оценка (на вкладке SEO), сведения, приватная ссылка и история изменений. */
    public function sidebar(?Model $record, string $mode): ?string
    {
        $permalink = $record === null ? null : (new PermalinkManager())->current($record);
        $authors = $record === null ? [] : Authors::emails(array_filter([(int) $record->getAttribute('created_by')]));

        return $this->seoScoreCard(
            $record,
            (string) ($record?->getAttribute('title') ?? ''),
            (string) ($record?->getAttribute('slug') ?? ''),
            $this->words($record),
            $this->seoOnly() ? 0 : $this->seoTabIndex(),
            $this->seoSkip(),
        ) . (string) view('cms::Admin.PostSidebar', [
            'updatedAt' => $record?->getAttribute('updated_at'),
            'author' => $authors[(int) ($record?->getAttribute('created_by') ?? 0)] ?? null,
            'permalink' => $permalink === null ? null : PermalinkManager::url($permalink->path),
            'history' => $record === null ? [] : $this->history($record),
            'shareUrl' => $record === null ? null : '/' . trim((string) config('admin.url', 'admin'), '/') . '/cms/' . $this->shareSegment() . '/' . $record->getKey() . '/share',
        ]);
    }

    /** Есть ли у пользователя право редактировать Blade (вкладка «Прототип»). Blade выполняет PHP на сервере. */
    protected function canBlade(): bool
    {
        try {
            $viewer = request()->user((config('admin.guard') ?: null));
        } catch (\Throwable) {
            return false;
        }

        return $viewer !== null && $viewer->hasPermissionTo((string) config('cms.page.blade_permission', 'page.blade'));
    }

    /** Номер вкладки SEO (нумерация с нуля): Содержимое, [Прототип], SEO. */
    protected function seoTabIndex(): int
    {
        return $this->canBlade() ? 2 : 1;
    }

    /** Номер вкладки «Предпросмотр»: после SEO и вкладок переводов (по одной на включённый язык). */
    protected function previewTabIndex(): int
    {
        return $this->seoTabIndex() + 1 + $this->translationTabCount();
    }

    /** Предпросмотр занимает всю ширину: сайдбар на этой вкладке скрыт. */
    public function sidebarHiddenOnTabs(): array
    {
        return $this->seoOnly() ? [] : [$this->previewTabIndex()];
    }

    /** Путь файла относительно проекта: для подписи над редактором Blade. */
    protected function relativePath(string $path): string
    {
        $base = rtrim(str_replace('\\', '/', base_path()), '/') . '/';

        return ltrim(str_replace($base, '', str_replace('\\', '/', $path)), '/');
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
                if (str_starts_with($field, 'translation_')) {
                    return sprintf((string) __('cms::cms.revisions.translation'), strtoupper(substr($field, 12)));
                }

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

    /**
     * Статус и дата публикации; адрес из заголовка, если не задан.
     * Статус ставят кнопки формы: «Черновик» → draft, «Опубликовать» → published (или scheduled, если дата в будущем).
     */
    public function filling(Request $request, ?Model $record, array $assign): array
    {
        $this->termBuffer = [];
        $this->seoBuffer = [];
        $this->resetTranslations();
        $this->commentsLocked = null;

        if ($assign === []) {
            return $assign;   // форма только с вкладкой SEO: колонки не трогаем
        }

        $manager = new PermalinkManager();
        $slug = strtolower(trim((string) ($assign['slug'] ?? '')));

        $assign['slug'] = $slug !== '' ? $slug : $manager->unique($this->prefix(), Slugger::slug((string) ($assign['title'] ?? '')), $record);

        $action = (string) $request->input('_action', '');
        $status = (string) ($assign['status'] ?? Status::DRAFT);
        $at = trim((string) ($assign['published_at'] ?? ''));

        if ($action === 'draft') {
            $status = Status::DRAFT;
        } elseif ($action === 'publish') {
            $at = $at !== '' ? $at : date('Y-m-d H:i:s');
            $status = strtotime($at) > time() ? Status::SCHEDULED : Status::PUBLISHED;
        } elseif (in_array($status, [Status::PUBLISHED, Status::SCHEDULED], true) && $at === '') {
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
        (new PermalinkManager())->assign($model, $this->prefix(), (string) $model->getAttribute('slug'));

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

        if ($this->commentsLocked !== null) {
            (new CommentLocks())->set($model, $this->commentsLocked);
            $this->commentsLocked = null;
        }

        $changes += $this->flushSeo($model);
        $changes += $this->flushTranslations($model);

        (new Revisions())->append($model, $changes, $this->userId($request));

        return null;
    }

    /** Совпадение адреса с чужим пермалинком или зарезервированным: ошибка в форме, а не молчаливая подмена. */
    protected function slugRule(?Model $record): \Closure
    {
        $prefix = $this->prefix();
        $reserved = [...$this->reservedSlugs(), ...($this->prefix() === '' ? $this->localeSlugs() : [])];

        return static function (string $attribute, mixed $value, \Closure $fail) use ($record, $prefix, $reserved): void {
            $slug = strtolower(trim((string) $value));

            if ($slug === '') {
                return;
            }

            if (!Slugger::isValid($slug)) {
                $fail((string) __('cms::cms.permalink.invalid'));
            } elseif (in_array($slug, $reserved, true)) {
                $fail((string) __('cms::cms.permalink.reserved'));
            } elseif ((new PermalinkManager())->isTaken($prefix, $slug, $record)) {
                $fail((string) __('cms::cms.permalink.taken'));
            }
        };
    }

    protected function userId(Request $request): ?int
    {
        $user = $request->user((config('admin.guard') ?: null));

        return $user === null ? null : (int) $user->getKey();
    }
}
