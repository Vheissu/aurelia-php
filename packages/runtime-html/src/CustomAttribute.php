<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Marks a class as a custom attribute.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class CustomAttribute
{
    /**
     * @param array<array-key, string|array<string,mixed>> $bindables
     * @param list<string> $aliases
     * @param list<mixed> $dependencies
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly array $bindables = [],
        public readonly array $aliases = [],
        public readonly string $defaultProperty = 'value',
        public readonly bool $noMultiBindings = false,
        public readonly array $dependencies = [],
    ) {
    }
}
