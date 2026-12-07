<?php

declare(strict_types=1);

namespace Aurelia\State;

use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\LifecycleHooks;

/**
 * Applies `#[FromState]` properties on view models at `hydrating` —
 * before the component's own `binding` runs.
 */
#[LifecycleHooks]
final class FromStateLifecycleHooks
{
    /** @var array<class-string, list<array{0: string, 1: \Closure, 2: string|null}>> */
    private static array $propertyCache = [];

    public function hydrating(object $vm, Controller $controller): void
    {
        $class = $vm::class;
        if (!isset(self::$propertyCache[$class])) {
            $props = [];
            foreach ((new \ReflectionClass($class))->getProperties() as $prop) {
                $attr = $prop->getAttributes(FromState::class)[0] ?? null;
                if ($attr !== null) {
                    $fs = $attr->newInstance();
                    $props[] = [$prop->getName(), $fs->getValue, $fs->store];
                }
            }
            self::$propertyCache[$class] = $props;
        }
        if (self::$propertyCache[$class] === []) {
            return;
        }
        $container = $controller->container;
        foreach (self::$propertyCache[$class] as [$name, $getValue, $storeName]) {
            $store = $storeName === null
                ? $container->get(Store::class)
                : $container->get(StoreRegistry::class)->getStore($storeName);
            $vm->{$name} = $getValue($store->getState());
            // keep the property live for the rest of the request —
            // dispatches from later hooks (binding, render-time
            // loading) must reach the view before it renders
            $store->subscribe(new FromStateUpdater($vm, $name, $getValue));
        }
    }
}

/**
 * Per-property state subscription: rewrites `vm->name` on every state
 * change. `Store::subscribe` dedupes by identity, so one instance per
 * property per VM is correct; the request-scoped store drops it with
 * the request.
 */
final class FromStateUpdater
{
    /** @param \Closure(mixed): mixed $getValue */
    public function __construct(
        private readonly object $vm,
        private readonly string $name,
        private readonly \Closure $getValue,
    ) {
    }

    public function handleStateChange(mixed $state, mixed $prevState): void
    {
        $this->vm->{$this->name} = ($this->getValue)($state);
    }
}
