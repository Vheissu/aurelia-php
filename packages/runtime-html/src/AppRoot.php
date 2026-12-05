<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * The mounted application root: component controller + host element +
 * owning document. Registered in the (per-request) container.
 */
final class AppRoot
{
    public function __construct(
        public ?Controller $controller = null,
        public ?\Dom\Node $host = null,
        public ?\Dom\Document $document = null,
    ) {
    }
}
