<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| json` — json_encode; arg = flags.
 */
#[ValueConverter(name: 'json')]
final class JsonValueConverter
{
    public function toView(mixed $value, mixed $flags = 0): mixed
    {
        $r = json_encode($value, (int) $flags);
        return $r === false ? null : $r;
    }
}
