<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

enum ExpressionType: string
{
    case None = 'None';
    case Interpolation = 'Interpolation';
    case IsIterator = 'IsIterator';
    case IsChainable = 'IsChainable';
    case IsFunction = 'IsFunction';
    case IsProperty = 'IsProperty';
    case IsCustom = 'IsCustom';
}
