<?php

declare(strict_types=1);

namespace Neo\Information\Markdown\Rendering;

use Neo\Information\Markdown\Contracts\TemplateRendererContract;
use Neo\Presentation\View\View;

/**
 * Рендер через View проекта: шаблоны синтаксисов лежат по абсолютным путям,
 * поэтому открываются через View::file().
 */
final class ViewRenderer implements TemplateRendererContract
{
    public function make(string $path, array $data = []): object
    {
        $html = $this->render($path, $data);

        return new class ($html) {
            public function __construct(private readonly string $html) {}

            public function render(): string
            {
                return $this->html;
            }

            public function __toString(): string
            {
                return $this->html;
            }
        };
    }

    public function render(string $path, array $data = []): string
    {
        return trim(View::file($path, $data));
    }
}
