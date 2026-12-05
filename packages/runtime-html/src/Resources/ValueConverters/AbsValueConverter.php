<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| abs` — absolute value.
 */
#[ValueConverter(name: 'abs')]
final class AbsValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))
            ? abs($value + 0)
            : $value;
    }
}
