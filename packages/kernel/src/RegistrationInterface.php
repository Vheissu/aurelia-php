<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

interface RegistrationInterface extends ResolverInterface
{
    public function register(Container $container, mixed $key = null): ResolverInterface;
}
