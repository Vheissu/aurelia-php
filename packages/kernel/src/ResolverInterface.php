<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

interface ResolverInterface
{
    public function resolve(Container $handler, Container $requestor): mixed;

    public function getFactory(Container $container): ?Factory;
}
