<?php

declare(strict_types=1);

namespace Neo\Presentation\View\Directives;

/** @section('content') ... @endsection — кусок страницы для @yield('content') родителя. */
class SectionDirective extends BasicDirective
{
    public string $directive = '@section';
    public ?string $directiveEnd = '@endsection';

    public function render(string $expression): string
    {
        return $this->php("\$this->sectionStart({$expression});");
    }

    public function close(): ?string
    {
        return $this->php('$this->sectionEnd();');
    }
}
