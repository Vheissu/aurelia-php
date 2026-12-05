<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class DestructuringAssignmentSingleExpression extends Expression
{
        public function __construct(
        public readonly Expression $target,
        public readonly Expression $source,
        public readonly ?Expression $initializer,
    ) {
        parent::__construct(AstKind::DestructuringAssignmentLeaf);
    }
}
