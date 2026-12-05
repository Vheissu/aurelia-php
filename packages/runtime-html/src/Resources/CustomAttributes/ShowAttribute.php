<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\CustomAttributes;

use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\CustomAttribute;

/**
 * `show.bind` — falsy values add `display:none` (merged into any existing
 * style attribute); truthy values leave the element alone.
 */
#[CustomAttribute(name: 'show', bindables: ['value'])]
final class ShowAttribute
{
    public mixed $value = false;

    public function __construct(
        private readonly ?\Dom\Element $element,
        /** @phpstan-ignore property.onlyWritten */
        private readonly Controller $controller,
    ) {
    }

    public function bound(Controller $initiator, ?Controller $parent): void
    {
        if ($this->element === null || \Aurelia\Runtime\Operators::truthy($this->value)) {
            return;
        }
        $el = $this->element;
        $style = (string) ($el->getAttribute('style') ?? '');
        $el->setAttribute('style', rtrim($style . ($style === '' || str_ends_with(rtrim($style), ';') ? '' : '; ') . 'display: none'));
    }
}
