<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * One instance per scope container: the factory creates it once and it
 * is registered on the topmost container of the requestor's chain
 * directly below the resolver's owner — the request container — so
 * every sibling branch under that scope shares it, not just the
 * requestor's subtree. Resolving directly on the owning container
 * returns a fresh instance without registering it (registering there
 * would merge the instance into an array resolver with this resolver
 * and recurse).
 */
final class ScopedResolver implements RegistrationInterface
{
    /**
     * @param \Closure(Container, Container): mixed $factory receives the
     * scope container and the requestor
     */
    public function __construct(
        public readonly mixed $key,
        private readonly \Closure $factory,
    ) {
    }

    public function register(Container $container, mixed $key = null): ResolverInterface
    {
        return $container->registerResolver($key ?? $this->key, $this);
    }

    public function resolve(Container $handler, Container $requestor): mixed
    {
        $target = $requestor;
        while (($p = $target->getParent()) !== null && $p !== $handler) {
            $target = $p;
        }
        if ($target !== $handler) {
            $existing = $target->getResolver($this->key, false);
            if ($existing !== null && $existing !== $this) {
                return $target->get($this->key);
            }
        }
        $instance = ($this->factory)($target, $requestor);
        if ($target !== $handler) {
            Registration::instance($this->key, $instance)->register($target);
        }
        return $instance;
    }

    public function getFactory(Container $container): ?Factory
    {
        return null;
    }
}
