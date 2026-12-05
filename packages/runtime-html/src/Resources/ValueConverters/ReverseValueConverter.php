<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| reverse` — array_reverse (reindexes ints) / reversed string.
 */
#[ValueConverter(name: 'reverse')]
final class ReverseValueConverter
{
    public function toView(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_reverse($value);
        }
        if (is_string($value)) {
            return implode('', array_reverse(mb_str_split($value)));
        }
        return $value;
    }
}
