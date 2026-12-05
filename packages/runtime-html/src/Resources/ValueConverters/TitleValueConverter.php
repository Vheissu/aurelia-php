<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| title` — ucwords-equivalent (MB_CASE_TITLE).
 */
#[ValueConverter(name: 'title')]
final class TitleValueConverter
{
    public function toView(mixed $value): mixed
    {
        return is_string($value) ? mb_convert_case($value, MB_CASE_TITLE) : $value;
    }
}
