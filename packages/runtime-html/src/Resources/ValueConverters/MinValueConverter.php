<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| min` — smallest array element.
 */
#[ValueConverter(name: 'min')]
final class MinValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_array($value) && $value !== [] ? min($value) : $value;
    }
}
