<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * Registers the class as a singleton when it is registered with (or jit-registered by)
 * a container. `scoped: true` registers in the requesting container (registerInRequestor).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Singleton
{
    public function __construct(
        public readonly bool $scoped = false,
    ) {
    }
}
