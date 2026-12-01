<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Closure;

use Neo\Network\Http\Request;

/**
 * Визуальный редактор. В колонке лежит JSON-документ Wex ({"root": {...}}), а не HTML:
 * страница записи и сайт выводят его директивой w-doc.
 */
final class Wysiwyg extends Field
{
    public string $view = 'admin::fields.wysiwyg';

    protected function configure(): void
    {
        $this->onIndex = false;
        $this->sortable = $this->filterable = $this->searchable = false;
        $this->rules = ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $value !== '' && !is_array(json_decode($value, true))) {
                $fail((string) __('admin::ui.validation.bad_doc'));
            }
        }];
    }

    public function assets(): array
    {
        return ['wex-doc', 'wex-editor'];
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        $raw = $raw === '' ? null : $raw;

        return $this->fillUsing !== null ? ($this->fillUsing)($raw, $request) : $raw;
    }

    public function toForm(mixed $value): mixed
    {
        $doc = is_string($value) ? json_decode($value, true) : $value;

        return is_array($doc) ? $doc : null;
    }
}
