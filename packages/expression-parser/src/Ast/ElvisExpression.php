<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

/**
 * PHP's Elvis operator: `a ?: b` evaluates to `a` when truthy else `b`
 * (the left side is evaluated once).
 */
final class ElvisExpression extends Expression
{
    public function __construct(
        public readonly Expression $left,
        public readonly Expression $right,
    ) {
        parent::__construct(AstKind::Elvis);
    }
}
