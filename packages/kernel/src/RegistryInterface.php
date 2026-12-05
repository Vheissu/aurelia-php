<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

interface RegistryInterface
{
    /**
     * @return mixed May return a ResolverInterface or Container, or nothing.
     */
    public function register(Container $container): mixed;
}
