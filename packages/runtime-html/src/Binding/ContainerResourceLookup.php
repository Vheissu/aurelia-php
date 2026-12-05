<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\Kernel\Container;
use Aurelia\Runtime\ResourceLookupInterface;

/**
 * Looks up value converters and binding behaviors through the container's
 * `au:resource:*` registrations.
 */
final class ContainerResourceLookup implements ResourceLookupInterface
{
    public function __construct(
        private readonly Container $container,
    ) {
    }

    public function valueConverter(string $name): object|array|null
    {
        $key = 'au:resource:value-converter:' . $name;
        return $this->container->has($key, true) ? $this->container->get($key) : null;
    }

    public function bindingBehavior(string $name): object|array|null
    {
        $key = 'au:resource:binding-behavior:' . $name;
        return $this->container->has($key, true) ? $this->container->get($key) : null;
    }
}
