<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class ArrayBindingPattern extends Expression
{
    /**
     * @param list<Expression> $elements
     */
    public function __construct(
        public readonly array $elements,
    ) {
        parent::__construct(AstKind::ArrayBindingPattern);
    }
}