<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Always resolves to null — tells the container not to inject a dependency.
 */
final class Ignore extends ClosureResolver
{
    public function __construct()
    {
        parent::__construct(null, static fn (): null => null);
    }
}
