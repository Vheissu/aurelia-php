<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * A convention view file discovered next to a component class: the file
 * path plus the engine its extension implies (null = Aurelia `.html`).
 */
final class AdjacentView
{
    public function __construct(
        public readonly string $file,
        public readonly ?string $engine,
    ) {
    }
}
