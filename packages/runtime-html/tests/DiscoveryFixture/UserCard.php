<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests\DiscoveryFixture;

use Aurelia\RuntimeHtml\Bindable;

// no #[CustomElement] — the neighbouring user-card.html makes this an element
final class UserCard
{
    #[Bindable]
    public string $who = '';
}
