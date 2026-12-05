<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Group;
use Modules\Admin\Fields\ID;
use Modules\Admin\Fields\Image;
use Modules\Admin\Fields\Tab;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\ResourceRequest;
use Modules\CMS\Admin\Fields\BladeEditor;
use Modules\CMS\Admin\Fields\PageRender;
use Modules\CMS\Admin\Fields\Permalink;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\Revisions;
use Modules\CMS\Services\Themes;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Страницы. Заголовок и адрес сверху, вкладки «Содержимое», «Прототип» (Blade файла страницы), «SEO», «Предпросмотр».
 *
 * Страница всегда привязана к Blade-файлу активной темы (src/UI/Themes/{Тема}/Pages/{Имя}.blade.php). Он создаётся при
 * первом сохранении из заготовки (config cms.page.stub), а до этого его можно править «с чистого листа» во вкладке
 * «Прототип». Файл на диске и есть источник правды: поменяли руками, админка покажет свежее.
 *
 * В Blade доступен $page со всеми полями этого ресурса ($page->title, $page->excerpt, $page->seo_title, дополнительные поля).
 * Не хватает полей: создайте app/Admin/CMS/Resources/PageResource.php (путь в config cms.resources.path), унаследуйте этот класс
 * и переопределите extraFields(). Значения лежат в pages.data (JSON). Вкладку «Прототип» видит только право page.blade.
 */
class PageResource extends ContentResource
{
    public static ?string $model = Page::class;
    public static ?string $slug = 'pages';
    public static int $order = 15;

    /** Накопленный текст Blade из вкладки «Прототип» (null: вкладки нет или она не менялась). */
    private ?string $bladeBuffer = null;

    protected function prefix(): string
    {
        return '';
    }

    protected function perm(): string
    {
        return 'page';
    }

    protected function mediaCollection(): string
    {
        return 'preview_image';
    }

    protected function shareSegment(): string
    {
        return 'pages';
    }

    /** У страницы нет текстового поля по умолчанию: проверка «текст от 300 слов» не применяется. */
    protected function seoSkip(): array
    {
        return ['content'];
    }

    /** @return list<string> */
    protected function reservedSlugs(): array
    {
        return array_values(array_map('strtolower', (array) config('cms.page.reserved', [])));
    }

    /** Есть ли у пользователя право редактировать Blade (вкладка «Прототип»). */
    protected function canBlade(): bool
    {
        try {
            $viewer = request()->user((string) config('admin.guard', 'web'));
        } catch (\Throwable) {
            return false;
        }

        return $viewer !== null && $viewer->hasPermissionTo((string) config('cms.page.blade_permission', 'page.blade'));
    }

    /** Порядок вкладок: Содержимое, [Прототип], SEO, Предпросмотр. */
    protected function seoTabIndex(): int
    {
        return $this->canBlade() ? 2 : 1;
    }

    /**
     * Дополнительные поля страницы (вкладка «Содержимое»). Переопределите в app/Admin/CMS/Resources/PageResource.php:
     * они сохраняются в pages.data и доступны в Blade как $page->имя.
     *
     * @return list<\Modules\Admin\Fields\Field|Group>
     */
    public function extraFields(ResourceRequest $request): array
    {
        return [];
    }

    public function fields(ResourceRequest $request): array
    {
        if ($this->seoOnly()) {
            return [
                ID::make()->sortable(),
                Text::make('cms::cms.post.title', 'title')->hideFromForm(),
                $this->seoTab('title', 'excerpt', '/'),
            ];
        }

        $record = $request->record();
        $tabs = [
            Tab::make('cms::cms.post.tab_edit', [
                Textarea::make('cms::cms.post.excerpt', 'excerpt')->rows(3)->rules('nullable', 'string', 'max:500')->hideFromIndex(),
                ...$this->extraFields($request),
                $this->taxonomyPanel(),
            ]),
        ];

        if ($this->canBlade()) {
            $template = $record === null ? '' : (string) $record->getAttribute('template');
            $tabs[] = Tab::make('cms::cms.page.tab_prototype', [
                BladeEditor::make('cms::cms.page.tab_prototype', 'blade')
                    ->file($template !== '' ? $this->relative(Themes::file($template)) : $this->relative(Themes::pagesDir()) . '/…')
                    ->draftKey($record === null ? 'new' : (string) $record->getKey())
                    ->default(Themes::stub())
                    ->loadUsing(static fn (Model $page): string => Themes::read((string) $page->getAttribute('template')) ?? Themes::stub())
                    ->saveUsing(function (Model $page, mixed $value): void {
                        $this->bladeBuffer = str_replace("\r\n", "\n", (string) $value);
                    }),
            ]);
        }

        $tabs[] = $this->seoTab('title', 'excerpt', '/', $record === null ? null : ($record->getFirstMediaUrl('preview_image') ?: null));
        $tabs[] = Tab::make('cms::cms.post.tab_preview', [
            PageRender::make('cms::cms.post.tab_preview', 'page_preview')
                ->url(static fn (Model $page): string => '/' . trim((string) config('admin.url', 'admin'), '/') . '/cms/preview/page/' . $page->getKey()),
        ]);

        return [
            ID::make()->sortable(),

            # Заголовок и адрес сверху, над вкладками, как в WordPress.
            Text::make('cms::cms.post.title', 'title')->rules('required', 'string', 'max:255'),
            Permalink::make('cms::cms.permalink.label', 'slug')->prefix('/')->from('title')
                ->rules('nullable', 'string', 'max:180', $this->slugRule($record))->hideFromIndex(),

            ...$tabs,

            ...$this->publicationAsides($record, Image::make('', 'preview_image')->media('preview_image', 'thumb')->maxKb(4096)->help('cms::cms.page.image_help')),
        ];
    }

    /** Значения формы: колонки и дополнительные поля из pages.data. */
    public function values(Model $record): array
    {
        $values = parent::values($record);
        $extra = $record instanceof Page ? $record->extra() : [];
        unset($values['data']);

        return $extra + $values;
    }

    /**
     * К общей логике добавляется: имя Blade-файла при создании (из заголовка, дальше не меняется) и перенос
     * значений дополнительных полей в pages.data.
     */
    public function filling(Request $request, ?Model $record, array $assign): array
    {
        $this->bladeBuffer = null;
        $assign = parent::filling($request, $record, $assign);

        if ($assign === []) {
            return $assign;
        }

        $data = $record instanceof Page ? $record->extra() : [];

        foreach ($this->extraNames($request, $record) as $name) {
            if (array_key_exists($name, $assign)) {
                $data[$name] = $assign[$name];
                unset($assign[$name]);
            }
        }

        $assign['data'] = $data === [] ? null : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($record === null) {
            $assign['template'] = Themes::nameFor((string) ($assign['title'] ?? ''));
        }

        return $assign;
    }

    /** После общей части: Blade-файл (создаётся из заготовки, если его нет) и правки из вкладки «Прототип». */
    public function afterSave(Request $request, Model $model, bool $creating, string $action): mixed
    {
        parent::afterSave($request, $model, $creating, $action);

        $template = (string) $model->getAttribute('template');
        $buffer = $this->bladeBuffer;
        $this->bladeBuffer = null;

        if ($template === '') {
            return null;
        }

        if ($buffer !== null && $buffer !== '' && $this->canBlade()) {
            if ($buffer !== Themes::read($template)) {
                Themes::write($template, $buffer);
                (new Revisions())->append($model, ['blade' => ['old' => null, 'new' => null]], $this->userId($request));
            }
        } else {
            Themes::ensure($template);
        }

        return null;
    }

    /**
     * Имена дополнительных полей (без полей со своим сохранением: те пишут себя сами).
     *
     * @return list<string>
     */
    private function extraNames(Request $request, ?Model $record): array
    {
        $names = [];
        $walk = static function (array $items) use (&$walk, &$names): void {
            foreach ($items as $item) {
                if ($item instanceof Group) {
                    $walk($item->children());
                } elseif ($item instanceof \Modules\Admin\Fields\Field && !$item->hasSaver()) {
                    $names[] = $item->name;
                }
            }
        };

        $walk($this->extraFields(new ResourceRequest($request, $record)));

        return $names;
    }

    private function relative(string $path): string
    {
        $base = rtrim(str_replace('\\', '/', base_path()), '/') . '/';

        return ltrim(str_replace($base, '', str_replace('\\', '/', $path)), '/');
    }
}
