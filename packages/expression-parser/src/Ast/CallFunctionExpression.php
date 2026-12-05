<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class CallFunctionExpression extends Expression
{
    /**
     * @param list<Expression> $args
     */
    public function __construct(
        public readonly Expression $func,
        public readonly array $args,
        public readonly bool $optional = false,
    ) {
        parent::__construct(AstKind::CallFunction);
    }
}