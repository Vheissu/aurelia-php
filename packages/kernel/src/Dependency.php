<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * A single resolved constructor dependency: a container key (class-string, string
 * key or ResolverInterface) or null meaning "use the parameter default".
 * @internal
 */
final class Dependency
{
    public function __construct(
        public readonly mixed $key,
        public readonly bool $hasDefault,
        public readonly mixed $default,
        public readonly bool $variadic,
    ) {
    }
}
