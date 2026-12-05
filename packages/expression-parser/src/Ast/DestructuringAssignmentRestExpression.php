<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class DestructuringAssignmentRestExpression extends Expression
{
    /**
     * @param list<string>|int $indexOrProperties
     */
    public function __construct(
        public readonly Expression $target,
        public readonly array|int $indexOrProperties,
    ) {
        parent::__construct(AstKind::DestructuringAssignmentLeaf);
    }
}
