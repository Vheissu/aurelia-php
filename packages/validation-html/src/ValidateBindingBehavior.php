<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;

use Aurelia\Kernel\DI;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Binding\Binding;
use Aurelia\RuntimeHtml\BindingBehavior;

/**
 * `& validate` — registers (element, object, property) with the
 * scoped `ValidationController` at bind time. Resolves the controller
 * via `newInstanceForScope` semantics: whoever resolves first (component
 * or behavior) creates the instance in the component's container, and
 * the whole subtree shares it through the container hierarchy.
 */
#[BindingBehavior(name: 'validate')]
final class ValidateBindingBehavior
{
    public function bind(Scope $scope, Binding $binding): void
    {
        $container = $binding->container();
        // find the scoped controller via the container hierarchy; create
        // one in this scope only when none was registered yet
        /** @var ValidationController $controller */
        $controller = $container->get(DI::optional(ValidationController::class))
            ?? $container->get(DI::newInstanceForScope(ValidationController::class));
        $controller->registerBinding($binding, new BindingInfo(
            $binding->target instanceof \Dom\Node ? $binding->target : null,
            $scope,
        ));
    }

    public function unbind(Scope $scope, Binding $binding): void
    {
        $container = $binding->container();
        $controller = $container->has(ValidationController::class, true)
            ? $container->get(ValidationController::class)
            : null;
        $controller?->unregisterBinding($binding);
    }
}
