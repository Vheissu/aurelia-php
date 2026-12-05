<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\BindingBehaviors;

use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\BindingBehavior;

/**
 * `& attr` — forces the binding to write through the attribute path.
 */
#[BindingBehavior(name: 'attr')]
final class AttrBindingBehavior
{
    public function bind(Scope $scope, object $binding): void
    {
        if (property_exists($binding, 'attrTarget')) {
            $binding->attrTarget = true;
        }
    }
}
