<?php

declare(strict_types=1);

namespace Neo\Presentation\View\Directives;

/**
 * @extends('layout') или @extends('layout', ['title' => 'X']) — первая строка дочернего шаблона.
 * Всё, что вне @section, отбрасывается; после выполнения рендерится родитель, в котором @yield
 * подставляет секции дочернего.
 */
class ExtendsDirective extends BasicDirective
{
    public string $directive = '@extends';

    public function render(string $expression): string
    {
        return $this->php("\$this->extendsView({$expression});");
    }
}
