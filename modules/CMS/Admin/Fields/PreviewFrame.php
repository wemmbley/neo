<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Fields;

use Closure;
use Modules\Admin\Fields\Field;
use Neo\Information\Persistence\ORM\Model;

/**
 * Вкладка предпросмотра: iframe с сохранённой версией записи (так, как её увидит посетитель).
 * Значения не хранит. Адрес iframe даёт ресурс: ->url(fn (Model $record): string => ...).
 */
final class PreviewFrame extends Field
{
    public string $view = 'cms::Fields.Preview';

    protected function configure(): void
    {
        $this->onIndex = $this->onDetail = false;
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->saveUsing = static function (): void {};   // ничего не пишем в модель
    }

    public function url(Closure $callback): static
    {
        return $this->loadUsing($callback);
    }
}
