<?php

declare(strict_types=1);

namespace Aurelia\I18n\ValueConverters;

use Aurelia\I18n\I18N;
use Aurelia\RuntimeHtml\ValueConverter;

/** `| t` — translate a key. Extra args become params by position. */
#[ValueConverter(name: 't')]
final class TValueConverter
{
    public function __construct(private readonly ?I18N $i18n = null)
    {
    }

    public function toView(mixed $value, mixed ...$args): string
    {
        return $this->i18n?->tr((string) $value, $args[0] ?? []) ?? (string) $value;
    }
}
