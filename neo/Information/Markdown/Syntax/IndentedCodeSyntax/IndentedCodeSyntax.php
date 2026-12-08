<?php

declare(strict_types=1);

namespace Neo\Information\Markdown\Syntax\IndentedCodeSyntax;

use Neo\Information\Markdown\Contracts\BlockSyntaxContract;
use Neo\Information\Markdown\Engine\Context;
use Neo\Information\Markdown\Engine\Hit;
use Neo\Information\Markdown\Engine\Lines;
use Neo\Information\Markdown\Engine\Text;
use Neo\Information\Markdown\Syntax\BasicSyntax;
use Neo\Information\Markdown\Syntax\CodeBlockSyntax\CodeBlockSyntax;
use Neo\Information\Markdown\Syntax\CodeBlockSyntax\CodeBlockSyntaxTransfer;

/**
 * Блок кода отступом в 4 пробела (или таб). Не прерывает абзац; вывод тот же, что у ``` без языка.
 */
class IndentedCodeSyntax extends BasicSyntax implements BlockSyntaxContract
{
    public function __construct(
        public CodeBlockSyntaxTransfer $config,
    ) {}

    public static function priority(): int
    {
        // После списков (70): отступ внутри пункта относится к пункту.
        return 85;
    }

    public static function template(): string
    {
        return CodeBlockSyntax::template();
    }

    public static function matchBlock(Lines $lines, Context $context): ?Hit
    {
        if (!$lines->standalone() || Text::indent($lines->current()) < 4) {
            return null;
        }

        $body = [];
        $taken = 0;

        for ($n = 0; ($line = $lines->peek($n)) !== null; $n++) {
            if (Text::blank($line)) {
                $body[] = '';

                continue;
            }

            if (Text::indent($line) < 4) {
                break;
            }

            $body[] = Text::outdent($line, 4);
            $taken = $n + 1;
        }

        // Пустые строки в конце блока в код не входят.
        return new Hit($taken, ['lang' => null, 'code' => implode("\n", array_slice($body, 0, $taken))]);
    }
}
