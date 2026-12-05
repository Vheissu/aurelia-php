<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| sum` — array_sum.
 */
#[ValueConverter(name: 'sum')]
final class SumValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_array($value) ? array_sum($value) : $value;
    }
}
