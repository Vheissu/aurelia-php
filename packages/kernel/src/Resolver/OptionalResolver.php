<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves the key if it is registered in the container tree, otherwise null.
 */
final class OptionalResolver extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): mixed => $requestor->has($key, true) ? $requestor->get($key) : null);
    }
}
