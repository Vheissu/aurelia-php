<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class ConditionalExpression extends Expression
{
        public function __construct(
        public readonly Expression $condition,
        public readonly Expression $yes,
        public readonly Expression $no,
    ) {
        parent::__construct(AstKind::Conditional);
    }
}