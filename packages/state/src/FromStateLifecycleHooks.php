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
        }
    }
}
