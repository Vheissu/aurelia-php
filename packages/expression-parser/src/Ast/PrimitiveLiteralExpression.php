<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class PrimitiveLiteralExpression extends Expression
{
        public function __construct(
        public readonly mixed $value,
    ) {
        parent::__construct(AstKind::PrimitiveLiteral);
    }
}