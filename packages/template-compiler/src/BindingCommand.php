<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Registers a class implementing BindingCommandInterface as a named
 * binding command resource.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class BindingCommand
{
    /**
     * @param list<string> $aliases
     */
    public function __construct(
        public readonly string $name,
        public readonly array $aliases = [],
    ) {
    }
}
