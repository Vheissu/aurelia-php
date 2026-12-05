<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Factory;
use Aurelia\Kernel\ResolverInterface;

/**
 * A resolver whose result is produced by a closure over the resolved key.
 * Basis of the named resolvers (lazy, optional, factory, ...).
 */
class ClosureResolver implements ResolverInterface
{
    /** @param \Closure(mixed, Container, Container): mixed $getter */
    public function __construct(
        public readonly mixed $key,
        private readonly \Closure $getter,
    ) {
    }

    public function resolve(Container $handler, Container $requestor): mixed
    {
        return ($this->getter)($this->key, $handler, $requestor);
    }

    public function getFactory(Container $container): ?Factory
    {
        return null;
    }
}
