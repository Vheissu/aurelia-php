<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class AccessScopeExpression extends Expression
{
        public function __construct(
        public readonly string $name,
        public readonly int $ancestor = 0,
        public readonly ?int $optionalAncestor = null,
    ) {
        parent::__construct(AstKind::AccessScope);
    }
}