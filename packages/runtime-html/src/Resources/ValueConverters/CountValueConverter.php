<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| count` — mb_strlen for strings, count for arrays/Countable; null -> 0.
 */
#[ValueConverter(name: 'count')]
final class CountValueConverter
{
    public function toView(mixed $value): mixed
    {
        return match (true) {
            is_string($value) => mb_strlen($value),
            is_array($value) => count($value),
            $value instanceof \Countable => $value->count(),
            $value === null => 0,
            default => null,
        };
    }
}
