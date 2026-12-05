<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * `...$bindables`/`...prop` on a custom element: evaluates the expression
 * (or takes the named context value) and assigns each key to the element's
 * bindables.
 */
final class SpreadValueBinding extends Binding
{
    protected function updateTarget(mixed $value): void
    {
        $vm = $this->target;
        if (!is_object($vm) || (!is_array($value) && !is_object($value))) {
            return;
        }
        $ctrl = $this->ownerController;
        $def = $ctrl->definition;
        $bindables = $def !== null ? $ctrl->bindablesInfo() : null;
        foreach ((array) (is_object($value) ? get_object_vars($value) : $value) as $key => $v) {
            $bindable = $bindables?->bindables[$key] ?? null;
            if ($bindable !== null) {
                $vm->{$bindable->name} = $bindable->coerce($v);
            } else {
                $vm->{$key} = $v;
            }
        }
    }
}
