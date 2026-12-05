<?php

declare(strict_types=1);

namespace Aurelia\I18n\BindingBehaviors;

use Aurelia\I18n\I18N;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\BindingBehavior;

/** `& t` — translate the bound value before it reaches the target. */
#[BindingBehavior(name: 't')]
final class TBindingBehavior
{
    public function __construct(private readonly ?I18N $i18n = null)
    {
    }

    public function bind(Scope $scope, object $binding): void
    {
        if (property_exists($binding, 'postProcessors')) {
            $i18n = $this->i18n;
            $binding->postProcessors[] = fn (mixed $v) => $i18n?->tr((string) $v) ?? (string) $v;
        }
    }
}
