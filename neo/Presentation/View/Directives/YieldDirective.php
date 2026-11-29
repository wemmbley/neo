<?php

declare(strict_types=1);

namespace Neo\Presentation\View\Directives;

/** @yield('content') или @yield('title', 'Значение по умолчанию') — вывод секции дочернего шаблона. */
class YieldDirective extends BasicDirective
{
    public string $directive = '@yield';

    public function render(string $expression): string
    {
        return $this->echo("\$this->yieldSection({$expression})");
    }
}
