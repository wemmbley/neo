<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin\Fields;

use Neo\Network\Http\Request;
use Neo\Security\Crypt\Crypt;

/**
 * Пароль. Не попадает в таблицу, на страницу записи и в Wex-state;
 * при редактировании пустое поле значит «не менять».
 */
final class Password extends Field
{
    public string $view = 'admin::fields.password';

    protected function configure(): void
    {
        $this->onIndex = $this->onDetail = false;
        $this->sortable = $this->filterable = $this->searchable = false;
    }

    public function isSecret(): bool
    {
        return true;
    }

    public function toForm(mixed $value): mixed
    {
        return '';
    }

    public function fromInput(mixed $raw, Request $request): mixed
    {
        if ($raw === null || $raw === '') {
            return self::SKIP;
        }

        return $this->fillUsing !== null
            ? ($this->fillUsing)($raw, $request)
            : Crypt::hash((string) $raw);
    }
}
