<?php

declare(strict_types=1);

namespace Neo\Information\Markdown\Syntax\AlertSyntax;

use Neo\Information\Markdown\Contracts\BlockSyntaxContract;
use Neo\Information\Markdown\Engine\Context;
use Neo\Information\Markdown\Engine\Hit;
use Neo\Information\Markdown\Engine\Lines;
use Neo\Information\Markdown\Syntax\BasicSyntax;

/**
 * GitHub-алерты:
 *
 *     > [!NOTE]
 *     > Текст заметки.
 *
 * Типы: NOTE, TIP, IMPORTANT, WARNING, CAUTION. Остальное содержимое цитаты разбирается как обычный markdown.
 */
class AlertSyntax extends BasicSyntax implements BlockSyntaxContract
{
    public const TITLES = [
        'note' => 'Заметка',
        'tip' => 'Совет',
        'important' => 'Важно',
        'warning' => 'Внимание',
        'caution' => 'Осторожно',
    ];

    public function __construct(
        public AlertSyntaxTransfer $config,
    ) {}

    public static function priority(): int
    {
        // Раньше обычной цитаты (50): иначе `> [!NOTE]` станет её первой строкой.
        return 45;
    }

    public static function matchBlock(Lines $lines, Context $context): ?Hit
    {
        if (preg_match('~^ {0,3}> ?\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\][ \t]*$~i', $lines->current(), $head) !== 1) {
            return null;
        }

        $inner = [];

        for ($n = 1; ($line = $lines->peek($n)) !== null; $n++) {
            if (preg_match('~^ {0,3}> ?(.*)$~', $line, $m) !== 1) {
                break;
            }

            $inner[] = $m[1];
        }

        $type = strtolower($head[1]);
        $elements = $context->blocks($inner, $lines->number() );

        return new Hit($n, [
            'type' => $type,
            'title' => self::TITLES[$type],
            'content' => implode("\n", array_column($elements, 'html')),
        ]);
    }
}
