<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| truncate` — mb_substr to length + suffix (default …).
 */
#[ValueConverter(name: 'truncate')]
final class TruncateValueConverter
{
    public function toView(mixed $value, mixed $length = 50, mixed $suffix = "\u{2026}"): mixed
    {
        if (!is_string($value)) {
            return $value;
        }
        $len = (int) $length;
        return mb_strlen($value) > $len
            ? mb_substr($value, 0, max(0, $len)) . (string) $suffix
            : $value;
    }
}
