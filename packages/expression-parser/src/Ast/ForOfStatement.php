<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

final class ForOfStatement extends Expression
{
        public function __construct(
        public readonly Expression $declaration,
        public readonly Expression $iterable,
        public readonly int $semiIdx,
    ) {
        parent::__construct(AstKind::ForOfStatement);
    }
}