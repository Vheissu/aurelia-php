<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| max` — largest array element.
 */
#[ValueConverter(name: 'max')]
final class MaxValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_array($value) && $value !== [] ? max($value) : $value;
    }
}
