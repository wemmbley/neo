<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Fields;

use Modules\Admin\Fields\Text;

/**
 * Адрес (slug) сущности. Пока заголовок набирается, адрес подставляется сам (кириллица в латиницу, через дефис),
 * поле закрыто карандашом: нажмите на него, чтобы изменить адрес вручную. У уже сохранённой сущности адрес
 * автоматически не меняется. Логика в public/Resources/JS/cms-admin.min.js.
 */
final class Permalink extends Text
{
    public string $view = 'cms::Fields.Permalink';

    /** Что показывать перед полем: «/post/». */
    public string $prefix = '/';

    /** Имя поля, из которого строится адрес. */
    public string $source = 'title';

    public function prefix(string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    public function from(string $field): static
    {
        $this->source = $field;

        return $this;
    }

    public function assets(): array
    {
        return ['cms-admin'];
    }
}
