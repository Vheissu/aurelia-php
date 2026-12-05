<?php

declare(strict_types=1);

namespace Aurelia\State;

/**
 * Assigns a state-derived value to a component property before `binding`.
 * The getter is a static closure `(array|object $state) => mixed`;
 * `$store` selects a named store ('default' when omitted).
 *
 * ```php
 * #[FromState(static function (array $s) { return $s['items']; })]
 * public array $items = [];
 * ```
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class FromState
{
    public function __construct(
        public readonly \Closure $getValue,
        public readonly ?string $store = null,
    ) {
    }
}
