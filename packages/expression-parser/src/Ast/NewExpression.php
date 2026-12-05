<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class NewExpression extends Expression
{
    /**
     * @param list<Expression> $args
     */
    public function __construct(
        public readonly Expression $func,
        public readonly array $args,
    ) {
        parent::__construct(AstKind::New);
    }
}