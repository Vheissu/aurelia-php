<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Marks a class as a binding behavior resource. Default name: camelCase of
 * the class short name minus the `BindingBehavior` suffix.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class BindingBehavior
{
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $mode = null,
    ) {
    }
}
