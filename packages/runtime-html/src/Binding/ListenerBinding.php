<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\Runtime\Scope;

/**
 * `click.trigger`/`capture` event bindings. Server render has no events;
 * binding is a no-op (spec: event bindings produce nothing).
 */
final class ListenerBinding extends Binding
{
    public function bind(Scope $scope): void
    {
        $this->isBound = true;
        $this->scope = $scope;
    }

    protected function updateTarget(mixed $value): void
    {
    }
}
