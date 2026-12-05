<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class ArrowFunction extends Expression
{
    /**
     * @param list<Expression> $args
     */
    public function __construct(
        public readonly array $args,
        public readonly Expression $body,
        public readonly bool $rest = false,
    ) {
        parent::__construct(AstKind::ArrowFunction);
    }
}