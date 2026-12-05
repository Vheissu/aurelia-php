<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| upper` — mb_strtoupper.
 */
#[ValueConverter(name: 'upper')]
final class UpperValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_string($value) ? mb_strtoupper($value) : $value;
    }
}
