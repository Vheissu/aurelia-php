<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class AccessBoundaryExpression extends Expression
{
        public function __construct(

    ) {
        parent::__construct(AstKind::AccessBoundary);
    }
}