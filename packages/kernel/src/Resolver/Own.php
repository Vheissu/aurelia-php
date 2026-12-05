<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves only when the key is registered on the requesting container itself.
 */
final class Own extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): mixed => $requestor->has($key, false) ? $requestor->get($key) : null);
    }
}
