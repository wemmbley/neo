<?php

declare(strict_types=1);

namespace Modules\Admin\Fields;

/**
 * Панель боковой колонки формы: Aside::make('Публикация', [Select::make(...), ...]).
 * Поля внутри обычные: у них те же значения, правила и сохранение, что у полей основной части, только рисуются
 * справа, а не в теле формы. Работает на верхнем уровне fields() (не внутри Tab и Panel).
 */
final class Aside extends Group {}
