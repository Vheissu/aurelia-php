<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

final class InstanceProvider implements DisposableResolverInterface
{
    private mixed $instance;
    private readonly ?string $type;

    public function __construct(
        private readonly ?string $name = null,
        mixed $instance = null,
        ?string $type = null,
    ) {
        $this->instance = $instance;
        $this->type = $type;
    }

    public function prepare(mixed $instance): void
    {
        $this->instance = $instance;
    }

    public function resolve(Container $handler, Container $requestor): mixed
    {
        if ($this->instance === null) {
            throw KernelException::create(KernelError::NoInstanceProvided, $this->name);
        }
        return $this->instance;
    }

    public function getFactory(Container $container): ?Factory
    {
        return $this->type === null ? null : $container->getFactory($this->type);
    }

    public function dispose(): void
    {
        $this->instance = null;
    }
}
