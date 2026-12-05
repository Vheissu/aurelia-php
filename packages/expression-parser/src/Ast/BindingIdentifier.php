<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class BindingIdentifier extends Expression
{
        public function __construct(
        public readonly string $name,
    ) {
        parent::__construct(AstKind::BindingIdentifier);
    }
}