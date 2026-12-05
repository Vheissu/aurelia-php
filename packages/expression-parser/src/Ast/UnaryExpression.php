<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class UnaryExpression extends Expression
{
        public function __construct(
        public readonly string $operation,
        public readonly Expression $expression,
        public readonly int $pos = 0,
    ) {
        parent::__construct(AstKind::Unary);
    }
}