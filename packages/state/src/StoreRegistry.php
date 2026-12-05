<?php

declare(strict_types=1);

namespace Aurelia\State;

/**
 * Named-store lookup — request-scoped like the stores it holds.
 */
final class StoreRegistry
{
    /** @var array<string, Store> */
    private array $stores = [];

    public function registerStore(string $name, Store $store): void
    {
        $this->stores[$name] = $store;
    }

    public function getStore(string $name): Store
    {
        return $this->stores[$name]
            ?? throw new \RuntimeException("AUR0900: no store registered with name '{$name}'");
    }

    public function hasStore(string $name): bool
    {
        return isset($this->stores[$name]);
    }
}
