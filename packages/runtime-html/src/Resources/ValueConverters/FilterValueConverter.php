<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| filter` — array_filter; arg = Closure (value, key) or truthy filter.
 */
#[ValueConverter(name: 'filter')]
final class FilterValueConverter
{
    public function toView(mixed $value, mixed $callback = null): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!$callback instanceof \Closure) {
            return array_filter($value);
        }
        return array_filter($value, $callback, ARRAY_FILTER_USE_BOTH);
    }
}
