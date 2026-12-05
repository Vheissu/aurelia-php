<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class TemplateExpression extends Expression
{
    /**
     * @param list<string> $cooked
     * @param list<Expression> $expressions
     */
    public function __construct(
        public readonly array $cooked,
        public readonly array $expressions,
    ) {
        parent::__construct(AstKind::Template);
    }
}