<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves a key with resource semantics: leaf (requesting) container, then root —
 * skipping middle containers.
 */
final class ResourceResolver extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): mixed => $requestor->has($key, false)
            ? $requestor->get($key)
            : $requestor->root->get($key));
    }
}
