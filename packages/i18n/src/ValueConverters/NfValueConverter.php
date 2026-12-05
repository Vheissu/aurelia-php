<?php

declare(strict_types=1);

namespace Aurelia\I18n\ValueConverters;

use Aurelia\I18n\I18N;
use Aurelia\RuntimeHtml\ValueConverter;

/** `| nf` — Intl number format. */
#[ValueConverter(name: 'nf')]
final class NfValueConverter
{
    public function __construct(private readonly ?I18N $i18n = null)
    {
    }

    public function toView(mixed $value, mixed ...$args): string
    {
        return $this->i18n?->nf($value + 0, $args[0] ?? [], $args[1] ?? null) ?? (string) $value;
    }
}
