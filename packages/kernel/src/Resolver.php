<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/** @internal */
final class Resolver implements RegistrationInterface
{
    /** @internal */
    public mixed $key;
    /** @internal */
    public ResolverStrategy $strategy;
    /** @internal */
    public mixed $state;

    private bool $resolving = false;

    /**
     * When resolving a singleton, the internal state is changed,
     * so cache the original constructable factory for future requests
     * @internal
     */
    private ?Factory $cachedFactory = null;

    public function __construct(mixed $key, ResolverStrategy $strategy, mixed $state)
    {
        $this->key = $key;
        $this->strategy = $strategy;
        $this->state = $state;
    }

    public function register(Container $container, mixed $key = null): ResolverInterface
    {
        return $container->registerResolver($key ?? $this->key, $this);
    }

    public function resolve(Container $handler, Container $requestor): mixed
    {
        switch ($this->strategy) {
            case ResolverStrategy::Instance:
                return $this->state;
            case ResolverStrategy::Singleton:
                if ($this->resolving) {
                    throw KernelException::create(KernelError::CyclicDependency, is_string($this->state) ? $this->state : get_debug_type($this->state));
                }
                $this->resolving = true;
                try {
                    $this->state = ($this->cachedFactory = $handler->getFactory($this->state))->construct($requestor);
                } finally {
                    $this->resolving = false;
                }
                $this->strategy = ResolverStrategy::Instance;
                return $this->state;
            case ResolverStrategy::Transient:
                // Always create transients from the requesting container
                $factory = $handler->getFactory($this->state);
                return $factory->construct($requestor);
            case ResolverStrategy::Callback:
                assert(is_callable($this->state));
                return ($this->state)($handler, $requestor, $this);
            case ResolverStrategy::ArrayStrategy:
                assert(is_array($this->state) && $this->state[0] instanceof ResolverInterface);
                return $this->state[0]->resolve($handler, $requestor);
            case ResolverStrategy::Alias:
                return $requestor->get($this->state);
            default:
                throw KernelException::create(KernelError::InvalidResolverStrategy, $this->strategy->value ?? -1);
        }
    }

    public function getFactory(Container $container): ?Factory
    {
        switch ($this->strategy) {
            case ResolverStrategy::Singleton:
            case ResolverStrategy::Transient:
                return $container->getFactory($this->state);
            case ResolverStrategy::Alias:
                return $container->getResolver($this->state)?->getFactory($container);
            case ResolverStrategy::Instance:
                return $this->cachedFactory;
            default:
                return null;
        }
    }
}
