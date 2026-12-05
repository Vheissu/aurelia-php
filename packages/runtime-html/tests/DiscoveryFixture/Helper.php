<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests\DiscoveryFixture;

// no suffix, no adjacent template, no attribute -> not a resource
final class Helper
{
    public function go(): string
    {
        return 'x';
    }
}
