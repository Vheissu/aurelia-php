<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| ucfirst` — multibyte-safe first-letter uppercase.
 */
#[ValueConverter(name: 'ucfirst')]
final class UcfirstValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_string($value) && $value !== ''
            ? mb_strtoupper(mb_substr($value, 0, 1)) . mb_substr($value, 1)
            : $value;
    }
}
