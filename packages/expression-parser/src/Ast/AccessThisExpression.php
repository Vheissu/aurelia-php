<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class AccessThisExpression extends Expression
{
        public function __construct(
        public readonly int $ancestor = 0,
    ) {
        parent::__construct(AstKind::AccessThis);
    }
}