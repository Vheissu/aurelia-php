<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Shared base for custom element and custom attribute component definitions.
 */
abstract class ComponentDefinition
{
    /**
     * @param class-string|null $type
     * @param array<string, BindableDefinition> $bindables keyed by property name
     * @param list<string> $aliases
     * @param list<mixed> $dependencies
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $type = null,
        public array $bindables = [],
        public array $aliases = [],
        public array $dependencies = [],
    ) {
    }
}
