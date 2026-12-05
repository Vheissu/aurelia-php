<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class DestructuringAssignmentExpression extends Expression
{
    /**
     * @param list<DestructuringAssignmentSingleExpression|DestructuringAssignmentRestExpression|DestructuringAssignmentExpression> $list
     */
    public function __construct(
        AstKind $kind,
        public readonly array $list,
        public readonly ?Expression $source,
        public readonly ?Expression $initializer,
    ) {
        assert($kind === AstKind::ArrayDestructuring || $kind === AstKind::ObjectDestructuring);
        parent::__construct($kind);
    }
}
