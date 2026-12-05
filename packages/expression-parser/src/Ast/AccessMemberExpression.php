<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class AccessMemberExpression extends Expression
{
        public function __construct(
        public readonly bool $accessGlobal,
        public readonly Expression $object,
        public readonly string $name,
        public readonly bool $optional = false,
    ) {
        parent::__construct(AstKind::AccessMember);
    }
}