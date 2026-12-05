<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves to a callable `fn(...$args): object` constructing a new instance of the
 * key on every call, appending $args after the resolved dependencies.
 */
final class FactoryResolver extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): \Closure => static fn (mixed ...$args): object => $handler->getFactory($key)->construct($requestor, array_values($args)));
    }
}
