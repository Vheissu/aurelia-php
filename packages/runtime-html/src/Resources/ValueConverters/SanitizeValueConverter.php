<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| sanitize` — strips dangerous markup: script/style/iframe/object/
 * embed elements, `on*` attributes and `javascript:` URLs.
 */
#[ValueConverter(name: 'sanitize')]
final class SanitizeValueConverter
{
    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
    ) {
    }

    public function toView(mixed $untrustedMarkup): mixed
    {
        return $this->sanitizer->sanitize($untrustedMarkup);
    }
}
