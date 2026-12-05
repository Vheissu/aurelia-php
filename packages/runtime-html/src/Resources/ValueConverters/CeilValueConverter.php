<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| ceil` — ceil.
 */
#[ValueConverter(name: 'ceil')]
final class CeilValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))
            ? ceil((float) $value)
            : $value;
    }
}
