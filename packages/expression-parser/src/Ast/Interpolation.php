<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class Interpolation extends Expression
{
    public readonly bool $isMulti;
    public readonly ?Expression $firstExpression;

    /**
     * @param list<string> $parts
     * @param list<Expression> $expressions
     */
    public function __construct(
        public readonly array $parts,
        public readonly array $expressions = [],
    ) {
        parent::__construct(AstKind::Interpolation);
        $this->isMulti = count($expressions) > 1;
        $this->firstExpression = $expressions[0] ?? null;
    }
}
