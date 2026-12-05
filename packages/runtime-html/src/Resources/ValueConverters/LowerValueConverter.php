<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| lower` — mb_strtolower.
 */
#[ValueConverter(name: 'lower')]
final class LowerValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_string($value) ? mb_strtolower($value) : $value;
    }
}
