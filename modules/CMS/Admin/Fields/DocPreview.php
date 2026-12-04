<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Fields;

use Modules\Admin\Fields\Field;

/**
 * Вкладка «Предпросмотр»: заголовок, краткое описание и содержимое прямо из состояния формы, директивой w-doc
 * (плагин wex-doc). Без iframe и без запроса к серверу: несохранённые правки видны сразу. Значения не хранит.
 */
final class DocPreview extends Field
{
    public string $view = 'cms::Fields.DocPreview';

    /** Имя поля формы с заголовком. */
    public string $titleField = 'title';

    /** Имя поля формы с документом редактора. */
    public string $docField = 'description';

    protected function configure(): void
    {
        $this->onIndex = $this->onDetail = false;
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->saveUsing = static function (): void {};   // ничего не пишем в модель
    }

    public function fields(string $title, string $doc): static
    {
        $this->titleField = $title;
        $this->docField = $doc;

        return $this;
    }

    public function assets(): array
    {
        return ['wex-doc'];
    }
}
