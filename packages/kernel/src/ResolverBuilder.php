<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

final class ResolverBuilder
{
    public function __construct(
        private ?Container $container,
        private mixed $key,
    ) {
    }

    public function instance(mixed $value): ResolverInterface
    {
        return $this->registerResolver(ResolverStrategy::Instance, $value);
    }

    /** @param class-string $value */
    public function singleton(string $value): ResolverInterface
    {
        return $this->registerResolver(ResolverStrategy::Singleton, $value);
    }

    /** @param class-string $value */
    public function transient(string $value): ResolverInterface
    {
        return $this->registerResolver(ResolverStrategy::Transient, $value);
    }

    /** @param callable(Container, Container, ResolverInterface): mixed $value */
    public function callback(callable $value): ResolverInterface
    {
        return $this->registerResolver(ResolverStrategy::Callback, \Closure::fromCallable($value));
    }

    /** @param callable(Container, Container, ResolverInterface): mixed $value */
    public function cachedCallback(callable $value): ResolverInterface
    {
        return $this->registerResolver(ResolverStrategy::Callback, Registration::cacheCallbackResult(\Closure::fromCallable($value)));
    }

    public function aliasTo(mixed $destinationKey): ResolverInterface
    {
        return $this->registerResolver(ResolverStrategy::Alias, $destinationKey);
    }

    private function registerResolver(ResolverStrategy $strategy, mixed $state): ResolverInterface
    {
        $container = $this->container;
        $key = $this->key;
        $this->container = null;
        $this->key = null;
        assert($container !== null);
        return $container->registerResolver($key, new Resolver($key, $strategy, $state));
    }
}
