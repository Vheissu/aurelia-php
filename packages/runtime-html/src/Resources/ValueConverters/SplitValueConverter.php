<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| split` — explode into a list (empty separator splits chars).
 */
#[ValueConverter(name: 'split')]
final class SplitValueConverter
{
    /** @return list<string>|mixed */
    public function toView(mixed $value, mixed $separator = ','): mixed
    {
        if (!is_string($value)) {
            return $value;
        }
        $sep = (string) $separator;
        return $sep === '' ? mb_str_split($value) : explode($sep, $value);
    }
}
