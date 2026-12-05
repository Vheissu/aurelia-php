<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Declares a bindable property on a custom element/attribute.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER | \Attribute::IS_REPEATABLE)]
final class Bindable
{
    public function __construct(
        public readonly int|string|null $mode = null,
        public readonly ?string $attribute = null,
        public readonly mixed $set = null,
        public readonly bool $primary = false,
        public readonly ?string $name = null,
    ) {
    }
}
