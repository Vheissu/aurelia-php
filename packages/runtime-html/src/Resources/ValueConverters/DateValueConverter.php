<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| date` — format a DateTimeInterface, int timestamp or date string (default Y-m-d).
 */
#[ValueConverter(name: 'date')]
final class DateValueConverter
{
    public function toView(mixed $value, mixed $format = 'Y-m-d'): mixed
    {
        $dt = match (true) {
            $value === null => null,
            $value instanceof \DateTimeInterface => $value,
            is_int($value) => new \DateTimeImmutable('@' . $value),
            is_string($value) => ctype_digit($value) || preg_match('/^-\d+$/', $value)
                ? new \DateTimeImmutable('@' . $value)
                : new \DateTimeImmutable($value),
            default => throw new \RuntimeException('The |date converter needs a DateTimeInterface, int timestamp or date string; got ' . get_debug_type($value)),
        };
        return $dt?->format((string) $format);
    }
}
