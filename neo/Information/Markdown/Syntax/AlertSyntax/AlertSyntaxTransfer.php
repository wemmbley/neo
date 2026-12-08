<?php

declare(strict_types=1);

namespace Neo\Information\Markdown\Syntax\AlertSyntax;

use Neo\Information\Transfer\Transfer;

class AlertSyntaxTransfer extends Transfer
{
    # Тип в нижнем регистре: note, tip, important, warning, caution
    #
    public string $type;

    # Подпись блока (по умолчанию русская: «Заметка», «Совет»…)
    #
    public string $title;

    # HTML содержимого (уже безопасный): {!! !!}
    #
    public string $content = '';
}
