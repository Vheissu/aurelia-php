<?php

declare(strict_types=1);

namespace App\ValueConverters;

final class ShoutValueConverter
{
    public function toView(mixed $value): string
    {
        return mb_strtoupper((string) $value);
    }
}
