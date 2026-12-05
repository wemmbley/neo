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
use Modules\CMS\Admin\Fields\DocPreview;
use Modules\CMS\Admin\Fields\Permalink;
use Modules\CMS\Models\Post;
use Modules\CMS\Support\DocRenderer;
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
            ];
        }

        $record = $request->record();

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
                $this->taxonomyPanel(),
            ]),

            $this->seoTab('title', 'excerpt', '/' . self::PREFIX . '/', $record === null ? null : ($record->getFirstMediaUrl('cover') ?: null)),

            Tab::make('cms::cms.post.tab_preview', [
                DocPreview::make('cms::cms.post.tab_preview', 'preview')->fields('title', 'description'),
            ]),

            ...$this->publicationAsides($record, Image::make('', 'cover')->media('cover', 'thumb')->maxKb(4096)->help('cms::cms.post.cover_help')),
        ];
    }
}
