<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves all registrations of a key with resource semantics (leaf + root only).
 */
final class AllResources extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): array => $requestor === $requestor->root
            ? $requestor->getAll($key, false)
            : ($requestor->has($key, false)
                ? [...$requestor->getAll($key, false), ...$requestor->root->getAll($key, false)]
                : $requestor->root->getAll($key, false)));
    }
}
