<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

/** @internal */
enum ArrowFnParams: int
{
    case Valid = 1;
    case Invalid = 2;
    case Default = 3;
    case Destructuring = 4;
}
