<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| map` — per-item Closure (value, key); preserves keys.
 */
#[ValueConverter(name: 'map')]
final class MapValueConverter
{
    public function toView(mixed $value, mixed $callback = null): mixed
    {
        if (!is_array($value) || !$callback instanceof \Closure) {
            return $value;
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = $callback($v, $k);
        }
        return $out;
    }
}
