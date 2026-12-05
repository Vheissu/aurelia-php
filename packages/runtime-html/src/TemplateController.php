<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Marks a class as a template controller (a custom attribute that wraps its
 * host element's content in an inner template it controls).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class TemplateController
{
    /**
     * @param array<array-key, string|array<string,mixed>> $bindables
     * @param list<string> $aliases
     * @param list<mixed> $dependencies
     * @param string|null $linkTarget chains this controller to a sibling TC
     *   on the same element (e.g. `else` -> `if`, `case` -> `switch`)
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly array $bindables = [],
        public readonly array $aliases = [],
        public readonly string $defaultProperty = 'value',
        public readonly array $dependencies = [],
        public readonly ?string $linkTarget = null,
    ) {
    }
}
