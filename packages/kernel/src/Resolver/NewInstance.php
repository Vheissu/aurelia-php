<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\DI;
use Aurelia\Kernel\KernelError;
use Aurelia\Kernel\KernelException;
use Aurelia\Kernel\RegistryInterface;

/** @internal */
final class NewInstance
{
    public static function create(mixed $key, Container $handler, Container $requestor): object
    {
        // 1. a factory registration for the key wins
        if (is_string($key) && $handler->hasFactory($key)) {
            return $handler->getFactory($key)->construct($requestor);
        }
        // 2. interface-ish key: needs a registration with a resolvable factory
        if (is_string($key) && (interface_exists($key) || enum_exists($key) || (class_exists($key) && (new \ReflectionClass($key))->isAbstract()))) {
            $resolver = $handler->getResolver($key, false);
            $factory = $resolver?->getFactory($handler);
            if ($factory !== null) {
                return $factory->construct($requestor);
            }
            throw KernelException::create(KernelError::InvalidNewInstanceOnInterface, $key);
        }
        // 2b. objects implementing the registry shape register a default first
        if ($key instanceof RegistryInterface) {
            $handler->register($key);
            $resolver = $handler->getResolver($key, false);
            $factory = $resolver?->getFactory($handler);
            if ($factory !== null) {
                return $factory->construct($requestor);
            }
            throw KernelException::create(KernelError::InvalidNewInstanceOnInterface, $key);
        }
        // 3. jit factory, in case of newInstanceOf(SomeClass)
        if (!is_string($key) || !class_exists($key)) {
            throw KernelException::create(KernelError::InvalidNewInstanceOnInterface, is_string($key) ? $key : get_debug_type($key));
        }
        return $handler->getFactory($key)->construct($requestor);
    }
}
