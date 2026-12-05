<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * PSR-11 not-found exception: thrown by Container::get when a key has no
 * registration and cannot be JIT-registered.
 */
final class KernelNotFoundException extends KernelException implements \Psr\Container\NotFoundExceptionInterface
{
}
