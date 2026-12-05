<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves all registrations of a key from the requesting container.
 */
final class All extends ClosureResolver
{
    public function __construct(mixed $key, bool $searchAncestors = false)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): array => $requestor->getAll($key, $searchAncestors));
    }
}
