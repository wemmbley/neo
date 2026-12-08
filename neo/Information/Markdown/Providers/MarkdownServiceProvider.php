<?php

declare(strict_types=1);

namespace Neo\Information\Markdown\Providers;

use Neo\Foundation\Kernel\ServiceProvider;
use Neo\Information\Markdown\Contracts\TemplateRendererContract;
use Neo\Information\Markdown\MarkdownManager;
use Neo\Information\Markdown\Rendering\ViewRenderer;
use Neo\Information\Markdown\Syntax\SyntaxRegistry;
use Neo\Information\Markdown\Transfer\MarkdownTransfer;

class MarkdownServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->singleton(MarkdownTransfer::class, fn (): MarkdownTransfer => new MarkdownTransfer($this->config()));

        // Реестр: встроенные синтаксисы + config['syntax'].
        $this->singleton(SyntaxRegistry::class, fn ($c): SyntaxRegistry => SyntaxRegistry::fromConfig(
            $c->make(MarkdownTransfer::class),
        ));

        $this->singleton(TemplateRendererContract::class, ViewRenderer::class);

        $this->singleton(MarkdownManager::class, fn ($c): MarkdownManager => new MarkdownManager(
            $c->make(MarkdownTransfer::class),
            $c->make(SyntaxRegistry::class),
            $c->make(TemplateRendererContract::class),
        ));

        $this->kernel->alias(MarkdownManager::class, 'markdown');

        // Менеджер создаётся сразу, чтобы фасад Markdown:: работал без make().
        // Синтаксисы, добавленные позже, попадают в тот же реестр.
        $this->make(MarkdownManager::class);
    }

    /**
     * Привязывает синтаксис к его Transfer и blade-шаблону.
     * Синтаксис с тем же name() заменяет существующий (в том числе встроенный).
     *
     *   $this->registerSyntax(VideoSyntax::class, VideoSyntaxTransfer::class, '/views/video.blade.php');
     *   $this->registerSyntax(HeaderOneSyntax::class, template: '/views/h1.blade.php');
     *
     * @param class-string<\Neo\Information\Markdown\Contracts\SyntaxContract> $syntax
     * @param class-string<\Neo\Information\Transfer\Transfer>|null            $transfer null — Transfer по умолчанию
     * @param string|null                                          $template null — шаблон по умолчанию
     */
    public function registerSyntax(string $syntax, ?string $transfer = null, ?string $template = null): static
    {
        $this->make(SyntaxRegistry::class)->register($syntax, $transfer, $template);

        return $this;
    }

    /**
     * Убирает синтаксис (класс или имя, например 'header-six').
     */
    public function unregisterSyntax(string $syntaxOrName): static
    {
        $this->make(SyntaxRegistry::class)->forget($syntaxOrName);

        return $this;
    }

    /**
     * Конфиг пакета: значения по умолчанию + config('markdown').
     *
     * @return array<string, mixed>
     */
    protected function config(): array
    {
        $defaults = require __DIR__ . '/../config/markdown.php';
        $custom = config('markdown') ?? [];

        $merged = array_replace_recursive($defaults, $custom);
        $merged['syntax'] = $custom['syntax'] ?? $defaults['syntax'];

        return $merged;
    }
}
