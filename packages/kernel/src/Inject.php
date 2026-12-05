<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * Declares the container key (or resolver) used to satisfy a constructor parameter.
 *
 * Usage: #[Inject(Foo::class)] or #[Inject(new Lazy(Foo::class))]
 */
#[\Attribute(\Attribute::TARGET_PARAMETER | \Attribute::TARGET_PROPERTY)]
final class Inject
{
    public function __construct(
        public readonly mixed $key,
    ) {
    }
}
