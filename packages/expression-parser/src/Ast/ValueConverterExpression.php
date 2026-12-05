<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class ValueConverterExpression extends Expression
{
    /**
     * @param list<Expression> $args
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly string $name,
        public readonly array $args,
    ) {
        parent::__construct(AstKind::ValueConverter);
    }
}