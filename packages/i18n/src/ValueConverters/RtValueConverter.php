<?php

declare(strict_types=1);

namespace Aurelia\I18n\ValueConverters;

use Aurelia\I18n\I18N;
use Aurelia\RuntimeHtml\ValueConverter;

/** `| rt` — relative time. */
#[ValueConverter(name: 'rt')]
final class RtValueConverter
{
    public function __construct(private readonly ?I18N $i18n = null)
    {
    }

    public function toView(mixed $value, mixed ...$args): string
    {
        return $this->i18n?->rt($value, $args[0] ?? [], $args[1] ?? null) ?? (string) $value;
    }
}
