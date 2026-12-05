<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests\DiscoveryFixture;

use Aurelia\RuntimeHtml\CustomElement;

// attribute wins over the suffix convention: element `x-badge`, not `overridden`
#[CustomElement(name: 'x-badge', template: '<i>overridden</i>')]
final class OverriddenCustomElement
{
}
