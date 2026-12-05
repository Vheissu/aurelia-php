<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| first` — first array element / first char.
 */
#[ValueConverter(name: 'first')]
final class FirstValueConverter
{
    public function toView(mixed $value): mixed
    {
        if (is_array($value)) {
            $k = array_key_first($value);
            return $k === null ? null : $value[$k];
        }
        if (is_string($value)) {
            return mb_substr($value, 0, 1);
        }
        return $value;
    }
}
