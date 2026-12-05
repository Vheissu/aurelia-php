<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Like ResourceResolver, but returns null when the key is registered neither in
 * the requesting container nor in the root.
 */
final class OptionalResource extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): mixed => $requestor->has($key, false)
            ? $requestor->get($key)
            : ($requestor->root->has($key, false) ? $requestor->root->get($key) : null));
    }
}
