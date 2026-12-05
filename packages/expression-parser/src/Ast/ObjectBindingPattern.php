<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class ObjectBindingPattern extends Expression
{
    /**
     * @param list<string> $keys
     * @param list<Expression> $values
     */
    public function __construct(
        public readonly array $keys,
        public readonly array $values,
    ) {
        parent::__construct(AstKind::ObjectBindingPattern);
    }
}