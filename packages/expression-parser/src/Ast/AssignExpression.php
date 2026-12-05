<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class AssignExpression extends Expression
{
        public function __construct(
        public readonly Expression $target,
        public readonly Expression $value,
        public readonly string $op = "=",
    ) {
        parent::__construct(AstKind::Assign);
    }
}