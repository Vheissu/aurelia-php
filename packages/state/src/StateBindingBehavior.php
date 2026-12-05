<?php

declare(strict_types=1);

namespace Aurelia\State;

use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Binding\Binding;
use Aurelia\RuntimeHtml\BindingBehavior;

/**
 * `& state` — evaluates the binding's expression against the store's
 * state scope (the component remains reachable via `$parent`). Optional
 * first arg selects a named store.
 */
#[BindingBehavior(name: 'state')]
final class StateBindingBehavior
{
    public function bind(Scope $scope, Binding $binding, mixed ...$args): void
    {
        $container = $binding->container();
        $storeName = $args[0] ?? null;
        /** @var Store $store */
        $store = is_string($storeName)
            ? $container->get(StoreRegistry::class)->getStore($storeName)
            : $container->get(Store::class);
        // resolve the state scope lazily so flush-time evaluation sees
        // dispatches that happened after this binding bound
        $binding->scopeFactory = static function (Scope $s) use ($store): Scope {
            $bc = $store->getState();
            return Scope::fromParent($s, $bc);
        };
    }
}
