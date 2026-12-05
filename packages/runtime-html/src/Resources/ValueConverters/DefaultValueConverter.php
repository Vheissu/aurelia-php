<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| default` — fallback when the value is null or ''.
 */
#[ValueConverter(name: 'default')]
final class DefaultValueConverter
{
    public function toView(mixed $value, mixed $fallback = ''): mixed
    {
        return $value === null || $value === '' ? $fallback : $value;
    }
}
