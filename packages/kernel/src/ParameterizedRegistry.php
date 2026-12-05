<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * An implementation of RegistryInterface that delegates registration to a
 * separately registered registry, passing along the parameters it was created with.
 */
final class ParameterizedRegistry implements RegistryInterface
{
    /**
     * @param list<mixed> $params
     */
    public function __construct(
        private readonly mixed $key,
        private readonly array $params,
    ) {
    }

    public function register(Container $container): mixed
    {
        if ($container->has($this->key, true)) {
            $registry = $container->get($this->key);
            if ($registry instanceof RegistryInterface) {
                return $registry->register($container, ...$this->params);
            }
            return null;
        }
        return $container->register(...array_filter($this->params, is_object(...)));
    }
}
