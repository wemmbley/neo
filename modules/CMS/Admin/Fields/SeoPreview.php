<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Fields;

use Modules\Admin\Fields\Field;

/**
 * Превью внутри панели вкладки SEO, обновляется при наборе (cms-admin.min.js):
 *   SeoPreview::google() выдача Google: заголовок, адрес, описание;
 *   SeoPreview::social() карточка при публикации в соцсетях (Open Graph).
 * Значений не хранит.
 */
final class SeoPreview extends Field
{
    public string $view = 'cms::Fields.GooglePreview';

    /** Поле формы с заголовком сущности (title у записи, name у термина). */
    public string $titleField = 'title';

    /** Поле формы с запасным описанием, если мета-описание пусто (excerpt у записи, description у термина). */
    public string $descriptionField = 'excerpt';

    /** Начало адреса: «/post/». */
    public string $prefix = '/';

    public string $host = '';
    public string $siteName = '';
    public ?string $image = null;

    protected function configure(): void
    {
        $this->onIndex = $this->onDetail = false;
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->saveUsing = static function (): void {};
        $this->host = (string) (parse_url(url('/'), PHP_URL_HOST) ?: '');
        $this->siteName = (string) config('app.name', 'Neo');
    }

    public static function google(string $titleField, string $descriptionField, string $prefix): static
    {
        $field = static::make('', 'seo_serp_' . $titleField);
        $field->titleField = $titleField;
        $field->descriptionField = $descriptionField;
        $field->prefix = $prefix;

        return $field;
    }

    public static function social(string $titleField, string $descriptionField, ?string $image = null): static
    {
        $field = static::make('', 'seo_og_card_' . $titleField);
        $field->view = 'cms::Fields.SocialPreview';
        $field->titleField = $titleField;
        $field->descriptionField = $descriptionField;
        $field->image = $image;

        return $field;
    }

    public function assets(): array
    {
        return ['cms-admin'];
    }
}
