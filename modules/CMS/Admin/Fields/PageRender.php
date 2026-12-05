<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Fields;

use Modules\Admin\Fields\Field;

/**
 * Вкладка «Предпросмотр» страницы: готовая страница, как её увидит посетитель. Blade выполняется на сервере, а стили
 * темы (Quas) работают только в браузере, поэтому HTML забирается запросом и показывается в изолированном
 * iframe (srcdoc, sandbox). Показана сохранённая версия. Адрес даёт ресурс через ->url().
 */
final class PageRender extends Field
{
    public string $view = 'cms::Fields.PageRender';

    protected function configure(): void
    {
        $this->onIndex = $this->onDetail = false;
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->saveUsing = static function (): void {};
    }

    public function url(\Closure $callback): static
    {
        return $this->loadUsing($callback);
    }

    public function assets(): array
    {
        return ['cms-blade-editor'];
    }
}
