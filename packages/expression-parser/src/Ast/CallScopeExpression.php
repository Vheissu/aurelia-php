<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class CallScopeExpression extends Expression
{
    /**
     * @param list<Expression> $args
     */
    public function __construct(
        public readonly string $name,
        public readonly array $args,
        public readonly int $ancestor = 0,
        public readonly bool $optional = false,
        public readonly ?int $optionalAncestor = null,
    ) {
        parent::__construct(AstKind::CallScope);
    }
}