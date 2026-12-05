<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| values` — array_values.
 */
#[ValueConverter(name: 'values')]
final class ValuesValueConverter
{
    /** @return list<mixed>|mixed */
    public function toView(mixed $value): mixed
    {
        return is_array($value) ? array_values($value) : $value;
    }
}
