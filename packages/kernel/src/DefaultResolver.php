<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

final class DefaultResolver
{
    public static function none(mixed $key, Container $handler): ResolverInterface
    {
        throw KernelException::create(KernelError::NoneResolverFound, $key);
    }

    public static function singleton(mixed $key, Container $handler): ResolverInterface
    {
        return new Resolver($key, ResolverStrategy::Singleton, $key);
    }

    public static function transient(mixed $key, Container $handler): ResolverInterface
    {
        return new Resolver($key, ResolverStrategy::Transient, $key);
    }
}
