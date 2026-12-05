<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves to a callable returning the key's value at call time.
 */
final class Lazy extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): \Closure => static fn (): mixed => $requestor->get($key));
    }
}
