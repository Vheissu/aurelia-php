<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| trim` — trims whitespace.
 */
#[ValueConverter(name: 'trim')]
final class TrimValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_string($value) ? trim($value) : $value;
    }
}
