<?php

declare(strict_types=1);

namespace Neo\Diagnostic\Profiler;

use RuntimeException;

/** Дерево вызовов не уложилось в лимит узлов: порог схлопывания надо поднять. */
final class TreeTooLarge extends RuntimeException {}
