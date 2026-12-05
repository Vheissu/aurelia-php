<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class CallMemberExpression extends Expression
{
    /**
     * @param list<Expression> $args
     */
    public function __construct(
        public readonly Expression $object,
        public readonly string $name,
        public readonly array $args,
        public readonly bool $optionalMember = false,
        public readonly bool $optionalCall = false,
    ) {
        parent::__construct(AstKind::CallMember);
    }
}