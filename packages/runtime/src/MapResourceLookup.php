<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

/** A simple name => instance map-based resource lookup. */
final class MapResourceLookup implements ResourceLookupInterface
{
    /**
     * @param array<string, object|array<string, mixed>> $valueConverters
     * @param array<string, object|array<string, mixed>> $bindingBehaviors
     */
    public function __construct(
        private readonly array $valueConverters = [],
        private readonly array $bindingBehaviors = [],
    ) {
    }

    public function valueConverter(string $name): object|array|null
    {
        return $this->valueConverters[$name] ?? null;
    }

    public function bindingBehavior(string $name): object|array|null
    {
        return $this->bindingBehaviors[$name] ?? null;
    }
}
