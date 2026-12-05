<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| keys` — array_keys.
 */
#[ValueConverter(name: 'keys')]
final class KeysValueConverter
{
    /** @return list<int|string>|mixed */
    public function toView(mixed $value): mixed
    {
        return is_array($value) ? array_keys($value) : $value;
    }
}
