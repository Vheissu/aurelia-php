<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

/**
 * A custom expression type. Custom parsing is out of scope for the expression
 * parser; an IsCustom parse wraps the raw string in this node.
 */
class CustomExpression extends Expression
{
        public function __construct(
        public readonly mixed $value,
    ) {
        parent::__construct(AstKind::Custom);
    }

    public function evaluate(mixed ...$params): mixed
    {
        return $this->value;
    }

    public function assign(mixed ...$params): mixed
    {
        return $params;
    }

    public function bind(mixed ...$params): void
    {
    }

    public function unbind(mixed ...$params): void
    {
    }
}
