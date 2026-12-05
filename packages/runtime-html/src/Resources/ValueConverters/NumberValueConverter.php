<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| number` — number_format(decimals, decPoint, thousandsSep).
 */
#[ValueConverter(name: 'number')]
final class NumberValueConverter
{
    public function toView(mixed $value, mixed $decimals = 0, mixed $decPoint = '.', mixed $thousandsSep = ','): mixed
    {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return $value;
        }
        return number_format((float) $value, (int) $decimals, (string) $decPoint, (string) $thousandsSep);
    }
}
