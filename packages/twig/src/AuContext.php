<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Aurelia\Kernel\Container;
use Aurelia\RuntimeHtml\Controller;

/**
 * The `_au` variable exposed to every Twig template rendered through the
 * view engine: the controller being rendered, its projected slot
 * contents (already-rendered HTML keyed by slot name), and the
 * component's container for helper lookups.
 */
final class AuContext
{
    /**
     * @param array<string, string|\Stringable> $slots rendered slot contents
     */
    public function __construct(
        public readonly Controller $controller,
        public readonly array $slots,
        public readonly Container $container,
    ) {
    }
}
