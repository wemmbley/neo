<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\ID;
use Modules\Admin\Fields\Image;
use Modules\Admin\Fields\Tab;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\Fields\Wysiwyg;
use Modules\Admin\ResourceRequest;
use Modules\CMS\Admin\Fields\BladeEditor;
use Modules\CMS\Admin\Fields\DocPreview;
use Modules\CMS\Admin\Fields\Permalink;
use Modules\CMS\Models\Post;
use Modules\CMS\Services\Revisions;
use Modules\CMS\Services\Themes;
use Modules\CMS\Support\DocRenderer;
use Neo\Network\Http\Request;
use Neo\Information\Persistence\ORM\Model;

/**
 * Записи. Заголовок и адрес сверху, под ними вкладки «Содержимое», «SEO» и «Предпросмотр» (w-doc, без iframe);
 * справа панели «Публикация» (статус, дата, «Черновик» / «Опубликовать») и «Обложка».
 */
class PostResource extends ContentResource
{
    public static ?string $model = Post::class;
    public static ?string $slug = 'posts';
    public static int $order = 10;

    /** Накопленный текст Blade из вкладки «Прототип» (null: вкладки нет). */
    private ?string $bladeBuffer = null;

    /** Префикс адреса записи: /post/{slug}. */
    public const PREFIX = 'post';

    protected function prefix(): string
    {
        return self::PREFIX;
    }

    protected function perm(): string
    {
        return 'post';
    }

    protected function mediaCollection(): string
    {
        return 'cover';
    }

    protected function shareSegment(): string
    {
        return 'posts';
    }

    /** @return array<string, array{type: string, label: string, max?: int}> */
    protected function translatable(): array
    {
        return [
            'title' => ['type' => 'text', 'label' => 'cms::cms.post.title'],
            'excerpt' => ['type' => 'textarea', 'label' => 'cms::cms.post.excerpt', 'max' => 500],
            'description' => ['type' => 'wysiwyg', 'label' => 'cms::cms.post.description'],
        ];
    }

    protected function words(?Model $record): int
    {
        return DocRenderer::wordCount($record?->getAttribute('description'));
    }

    public function fields(ResourceRequest $request): array
    {
        if ($this->seoOnly()) {
            return [
                ID::make()->sortable(),
                Text::make('cms::cms.post.title', 'title')->hideFromForm(),
                $this->seoTab(),
                ...$this->translationTabs(true),
            ];
        }

        $record = $request->record();
        $tabs = [
            Tab::make('cms::cms.post.tab_edit', [
                Textarea::make('cms::cms.post.excerpt', 'excerpt')->rows(3)->rules('nullable', 'string', 'max:500')->hideFromIndex(),
                Wysiwyg::make('cms::cms.post.description', 'description'),
                $this->taxonomyPanel(),
            ]),
        ];

        # «Прототип»: один Blade-файл темы (Blog/Post.blade.php) на все записи, поэтому правка видна сразу везде.
        if ($this->canBlade()) {
            $tabs[] = Tab::make('cms::cms.page.tab_prototype', [
                BladeEditor::make('cms::cms.page.tab_prototype', 'blade')
                    ->file($this->relativePath(Themes::postFile()))
                    ->draftKey('post')
                    ->notice('cms::cms.post.prototype_notice')
                    ->default(Themes::postStub())
                    ->loadUsing(static fn (Model $post): string => Themes::readPost() ?? Themes::postStub())
                    ->saveUsing(function (Model $post, mixed $value): void {
                        $this->bladeBuffer = str_replace("\r\n", "\n", (string) $value);
                    }),
            ]);
        }

        return [
            ID::make()->sortable(),

            # Заголовок и адрес сверху, над вкладками, как в WordPress.
            Text::make('cms::cms.post.title', 'title')->rules('required', 'string', 'max:255'),
            Permalink::make('cms::cms.permalink.label', 'slug')->prefix('/' . self::PREFIX . '/')->from('title')
                ->rules('nullable', 'string', 'max:180', $this->slugRule($record))
                ->hideFromIndex(),

            ...$tabs,

            $this->seoTab('title', 'excerpt', '/' . self::PREFIX . '/', $record === null ? null : ($record->getFirstMediaUrl('cover') ?: null)),

            ...$this->translationTabs(),

            Tab::make('cms::cms.post.tab_preview', [
                DocPreview::make('cms::cms.post.tab_preview', 'preview')->fields('title', 'description'),
            ]),

            ...$this->publicationAsides($record, Image::make('', 'cover')->media('cover', 'thumb')->maxKb(4096)->help('cms::cms.post.cover_help')),
        ];
    }

    /** Сбрасывает накопленный Blade перед новой записью формы. */
    public function filling(Request $request, ?Model $record, array $assign): array
    {
        $this->bladeBuffer = null;

        return parent::filling($request, $record, $assign);
    }

    /**
     * После общей части: правки из вкладки «Прототип» пишутся в Blog/Post.blade.php темы. Файл создаётся, только если
     * текст отличается от того, что запись выводит сейчас (текущего файла или заготовки): просто сохранив запись,
     * файл в теме создавать не нужно.
     */
    public function afterSave(Request $request, Model $model, bool $creating, string $action): mixed
    {
        parent::afterSave($request, $model, $creating, $action);

        $buffer = $this->bladeBuffer;
        $this->bladeBuffer = null;

        if ($buffer !== null && $buffer !== '' && $this->canBlade() && $buffer !== (Themes::readPost() ?? Themes::postStub())) {
            Themes::writePost($buffer);
            (new Revisions())->append($model, ['blade' => ['old' => null, 'new' => null]], $this->userId($request));
        }

        return null;
    }
}
