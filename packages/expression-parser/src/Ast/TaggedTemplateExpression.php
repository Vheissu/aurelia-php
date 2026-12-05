<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class TaggedTemplateExpression extends Expression
{
    /**
     * @param list<string> $cooked
     * @param list<string> $raw
     * @param list<Expression> $expressions
     */
    public function __construct(
        public readonly array $cooked,
        public readonly array $raw,
        public readonly Expression $func,
        public readonly array $expressions,
    ) {
        parent::__construct(AstKind::TaggedTemplate);
    }
}