<?php

declare(strict_types=1);

namespace Neo\Information\Markdown\Syntax\SetextHeaderSyntax;

use Neo\Information\Markdown\Contracts\BlockSyntaxContract;
use Neo\Information\Markdown\Engine\Context;
use Neo\Information\Markdown\Engine\Hit;
use Neo\Information\Markdown\Engine\Lines;
use Neo\Information\Markdown\Engine\Text;
use Neo\Information\Markdown\Syntax\Base\HeaderSyntaxTransfer;
use Neo\Information\Markdown\Syntax\BasicSyntax;

/**
 * Заголовок, подчёркнутый строкой `===` (уровень 1) или `---` (уровень 2). Подчёркивается одна строка текста,
 * которая не продолжает абзац.
 */
class SetextHeaderSyntax extends BasicSyntax implements BlockSyntaxContract
{
    public function __construct(
        public HeaderSyntaxTransfer $config,
    ) {}

    public static function priority(): int
    {
        // После всех блоков, которые сами начинаются с символов строки (списки, таблицы, html, медиа).
        return 96;
    }

    public static function template(): string
    {
        return __DIR__ . '/SetextHeaderSyntax.blade.php';
    }

    public static function matchBlock(Lines $lines, Context $context): ?Hit
    {
        if (!$lines->standalone()) {
            return null;
        }

        $line = $lines->current();
        $under = $lines->peek(1);

        if ($under === null || Text::indent($line) >= 4 || preg_match('~^ {0,3}(=+|-+)[ \t]*$~', $under, $m) !== 1) {
            return null;
        }

        $title = trim($line);

        if ($title === '') {
            return null;
        }

        $content = $context->inline($title);
        $text = $context->plain($content);

        return new Hit(2, [
            'level' => $m[1][0] === '=' ? 1 : 2,
            'content' => $content,
            'text' => $text,
            'id' => $context->slug($text !== '' ? $text : $title),
        ]);
    }
}
