<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class BindingBehaviorExpression extends Expression
{
    public readonly string $key;
    /**
     * @param list<Expression> $args
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly string $name,
        public readonly array $args,
    ) {
        parent::__construct(AstKind::BindingBehavior);
        $this->key = '_bb_' . $name;
    }
}
