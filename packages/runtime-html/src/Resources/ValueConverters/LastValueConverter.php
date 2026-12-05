<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| last` — last array element / last char.
 */
#[ValueConverter(name: 'last')]
final class LastValueConverter
{
    public function toView(mixed $value): mixed
    {
        if (is_array($value)) {
            $k = array_key_last($value);
            return $k === null ? null : $value[$k];
        }
        if (is_string($value)) {
            return mb_substr($value, -1);
        }
        return $value;
    }
}
