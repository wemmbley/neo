<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Fields;

use Modules\Admin\Fields\Field;

/**
 * Редактор Blade-файла страницы (вкладка «Прототип»): подсветка синтаксиса (wex-code), номера строк, поиск и замена,
 * отмена и возврат, индикатор несохранённых изменений и автосохранение черновика в браузере (public/Resources/JS/cms-blade-editor.min.js).
 * Содержимое читает и пишет ресурс страницы (файл на диске: источник правды), в модель поле не попадает.
 */
final class BladeEditor extends Field
{
    public string $view = 'cms::Fields.BladeEditor';

    /** Путь файла относительно проекта, для подписи над редактором. */
    public string $file = '';

    /** Предупреждение над редактором (например, что файл общий для всех записей). */
    public string $notice = '';

    /** Ключ автосохранения черновика (id страницы или «new»). */
    public string $draftKey = 'new';

    public function file(string $file): static
    {
        $this->file = $file;

        return $this;
    }

    public function notice(string $notice): static
    {
        $this->notice = \Modules\Admin\UI::text($notice);

        return $this;
    }

    public function draftKey(string $key): static
    {
        $this->draftKey = $key;

        return $this;
    }

    public function assets(): array
    {
        return ['wex-code', 'cms-blade-editor'];
    }
}
