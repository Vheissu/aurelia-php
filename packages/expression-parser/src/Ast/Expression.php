<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Ast;

use Aurelia\ExpressionParser\AstKind;

/**
 * Base type of every AST node. `$kind` mirrors the `$kind` string discriminant
 * of the TypeScript AST (AstKind::value === the TS kind string).
 */
abstract class Expression
{
    public readonly AstKind $kind;

    /** Raw source text this node was parsed from (top-level or ${} parts). */
    public ?string $sourceText = null;

    protected function __construct(AstKind $kind)
    {
        $this->kind = $kind;
    }
}
