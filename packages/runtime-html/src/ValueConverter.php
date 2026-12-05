<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Marks a class as a value converter resource. Default name: camelCase of
 * the class short name minus the `ValueConverter` suffix.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class ValueConverter
{
    public function __construct(
        public readonly ?string $name = null,
    ) {
    }
}
