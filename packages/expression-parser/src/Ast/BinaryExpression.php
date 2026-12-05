<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class BinaryExpression extends Expression
{
        public function __construct(
        public readonly string $operation,
        public readonly Expression $left,
        public readonly Expression $right,
    ) {
        parent::__construct(AstKind::Binary);
    }
}