<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\CustomAttributes;

use Aurelia\RuntimeHtml\CustomAttribute;

/**
 * `focus.bind` — no-op on the server (per spec).
 */
#[CustomAttribute(name: 'focus', bindables: ['value'])]
final class FocusAttribute
{
    public mixed $value = null;
}
