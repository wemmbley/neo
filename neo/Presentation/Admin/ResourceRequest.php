<?php

declare(strict_types=1);

namespace Neo\Presentation\Admin;

use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Контекст, в котором строится fields(): текущий запрос, запись (если есть) и страница.
 * Страницы: index, create, store, show, edit, update.
 */
final class ResourceRequest
{
    public function __construct(
        public readonly Request $request,
        public readonly ?Model $record = null,
        public readonly string $page = 'index',
    ) {}

    public function record(): ?Model
    {
        return $this->record;
    }

    public function id(): int|string|null
    {
        return $this->record?->getKey();
    }

    public function user(): mixed
    {
        return $this->request->user();
    }

    public function isIndex(): bool
    {
        return $this->page === 'index';
    }

    public function isCreating(): bool
    {
        return in_array($this->page, ['create', 'store'], true);
    }

    public function isUpdating(): bool
    {
        return in_array($this->page, ['edit', 'update'], true);
    }

    public function isShowing(): bool
    {
        return $this->page === 'show';
    }
}
