<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves a new instance of the key every time it is resolved.
 */
final class NewInstanceOf extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static fn (mixed $key, Container $handler, Container $requestor): object => NewInstance::create($key, $handler, $requestor));
    }
}
