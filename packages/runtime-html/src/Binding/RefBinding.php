<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * `element.ref`/`component.ref`/`controller.ref`/`<attr>.ref` — assigns the
 * referenced object to the property named by the source expression.
 */
final class RefBinding extends Binding
{
    public function bind(Scope $scope): void
    {
        if ($this->isBound) {
            return;
        }
        $this->isBound = true;
        $this->scope = $scope;
        $this->ensureParsed();
        /** @var \Aurelia\ExpressionParser\Ast\Expression $expr */
        $expr = $this->sourceExpression;
        Ast::assign($expr, $scope, $this, null, $this->target);
    }

    protected function updateTarget(mixed $value): void
    {
    }
}
