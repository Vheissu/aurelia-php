<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Dom\DomWriter;

/**
 * `${...}` interpolation bound to a DOM property or component bindable.
 * The source expression is an Interpolation AST.
 */
final class InterpolationBinding extends Binding
{
    protected function updateTarget(mixed $value): void
    {
        $target = $this->target;
        if ($target instanceof \Dom\Node) {
            DomWriter::setValue($this->ownerController, $target, $this->targetProperty, $value);
            return;
        }
        if (is_object($target)) {
            $target->{$this->targetProperty} = $value;
        }
    }
}
