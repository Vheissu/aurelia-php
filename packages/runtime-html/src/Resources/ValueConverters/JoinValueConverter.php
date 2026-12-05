<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| join` — implode items (default ', ').
 */
#[ValueConverter(name: 'join')]
final class JoinValueConverter
{
    public function toView(mixed $value, mixed $separator = ', '): mixed
    {
        if (!is_array($value) && !$value instanceof \Traversable) {
            return $value;
        }
        $parts = [];
        foreach ($value as $v) {
            $parts[] = \Aurelia\Runtime\Operators::stringify($v);
        }
        return implode((string) $separator, $parts);
    }
}
