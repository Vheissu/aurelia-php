<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| round` — round(value, precision).
 */
#[ValueConverter(name: 'round')]
final class RoundValueConverter
{
    public function toView(mixed $value, mixed $precision = 0): mixed
    {
        return is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))
            ? round((float) $value, (int) $precision)
            : $value;
    }
}
