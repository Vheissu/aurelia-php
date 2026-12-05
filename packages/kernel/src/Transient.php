<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * Registers the class as a transient when it is registered with (or jit-registered by)
 * a container: each resolution produces a new instance.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Transient
{
}
