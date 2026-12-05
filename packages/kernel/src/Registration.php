<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * Factory methods creating resolvers you can register with a container, e.g.
 * `$container->register(Registration::instance(Foo::class, new Foo()));`
 */
final class Registration
{
    public static function instance(mixed $key, mixed $value): Resolver
    {
        return new Resolver($key, ResolverStrategy::Instance, $value);
    }

    /** @param class-string $value */
    public static function singleton(mixed $key, string $value): Resolver
    {
        return new Resolver($key, ResolverStrategy::Singleton, $value);
    }

    /** @param class-string $value */
    public static function transient(mixed $key, string $value): Resolver
    {
        return new Resolver($key, ResolverStrategy::Transient, $value);
    }

    /**
     * One instance per scope container — registered on the topmost
     * container of the requestor's chain below the resolver's owner, so
     * every branch of that scope shares it (request-scoped services).
     *
     * @param callable(Container, Container): mixed $factory
     */
    public static function scoped(mixed $key, callable $factory): ScopedResolver
    {
        return new ScopedResolver($key, \Closure::fromCallable($factory));
    }

    /** @param callable(Container, Container, ResolverInterface): mixed $callback */
    public static function callback(mixed $key, callable $callback): Resolver
    {
        return new Resolver($key, ResolverStrategy::Callback, \Closure::fromCallable($callback));
    }

    /** @param callable(Container, Container, ResolverInterface): mixed $callback */
    public static function cachedCallback(mixed $key, callable $callback): Resolver
    {
        return new Resolver($key, ResolverStrategy::Callback, self::cacheCallbackResult(\Closure::fromCallable($callback)));
    }

    public static function aliasTo(mixed $originalKey, mixed $aliasKey): Resolver
    {
        return new Resolver($aliasKey, ResolverStrategy::Alias, $originalKey);
    }

    public static function defer(mixed $key, mixed ...$params): ParameterizedRegistry
    {
        return new ParameterizedRegistry($key, array_values($params));
    }

    /**
     * Wraps a resolve callback so its result is cached per (handler container, resolver).
     * @internal
     */
    /** @var \WeakMap<Container, \WeakMap<ResolverInterface, mixed>>|null */
    private static ?\WeakMap $containerLookup = null;

    /** @return \WeakMap<Container, \WeakMap<ResolverInterface, mixed>> */
    private static function newContainerMap(): \WeakMap
    {
        /** @var \WeakMap<Container, \WeakMap<ResolverInterface, mixed>> $m */
        $m = new \WeakMap();
        return $m;
    }

    /** @return \WeakMap<ResolverInterface, mixed> */
    private static function newResolverMap(): \WeakMap
    {
        /** @var \WeakMap<ResolverInterface, mixed> $m */
        $m = new \WeakMap();
        return $m;
    }

    public static function cacheCallbackResult(\Closure $fun): \Closure
    {
        $containerLookup = self::$containerLookup ??= self::newContainerMap();
        return static function (Container $handler, Container $requestor, ResolverInterface $resolver) use ($fun, $containerLookup): mixed {
            $resolverLookup = $containerLookup[$handler] ?? null;
            if ($resolverLookup === null) {
                $containerLookup[$handler] = $resolverLookup = self::newResolverMap();
            }
            if (isset($resolverLookup[$resolver])) {
                return $resolverLookup[$resolver];
            }
            $t = $fun($handler, $requestor, $resolver);
            $resolverLookup[$resolver] = $t;
            return $t;
        };
    }
}
