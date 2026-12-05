<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests\DiscoveryFixture;

// suffix convention: converter `shout`, no attribute needed
final class ShoutValueConverter
{
    public function toView(mixed $value): string
    {
        return mb_strtoupper((string) $value) . '!';
    }
}
