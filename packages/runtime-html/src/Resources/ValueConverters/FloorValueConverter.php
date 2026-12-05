<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| floor` — floor.
 */
#[ValueConverter(name: 'floor')]
final class FloorValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))
            ? floor((float) $value)
            : $value;
    }
}
