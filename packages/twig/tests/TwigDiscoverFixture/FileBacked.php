<?php

declare(strict_types=1);

namespace Aurelia\Twig\Tests\TwigDiscoverFixture;

use Aurelia\RuntimeHtml\Bindable;

final class FileBacked
{
    #[Bindable]
    public string $name = '?';
}
