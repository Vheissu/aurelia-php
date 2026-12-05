<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\BindingBehaviors;

use Aurelia\RuntimeHtml\BindingBehavior;

/**
 * Mode-only behavior: the mode was already chosen at compile time, so this
 * is an intentional no-op server-side.
 */
#[BindingBehavior(name: 'updateTrigger')]
final class UpdateTriggerBindingBehavior
{
}
