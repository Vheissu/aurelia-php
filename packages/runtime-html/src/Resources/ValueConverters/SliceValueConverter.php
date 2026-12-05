<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| slice` — array_slice / mb_substr(start, length).
 */
#[ValueConverter(name: 'slice')]
final class SliceValueConverter
{
    public function toView(mixed $value, mixed $start = 0, mixed $length = null): mixed
    {
        if (is_array($value)) {
            return array_slice($value, (int) $start, $length === null ? null : (int) $length);
        }
        if (is_string($value)) {
            return mb_substr($value, (int) $start, $length === null ? null : (int) $length);
        }
        return $value;
    }
}
