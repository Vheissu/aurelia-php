<?php

declare(strict_types=1);

namespace Aurelia\I18n\Resources;

/**
 * Per-element param bags shared between `t-params` and `t` attributes on
 * the same host — keyed by element (WeakMap; entries die with the doc).
 */
final class TParamsRegistry
{
    /** @var \WeakMap<\Dom\Element, array<string, mixed>>|null */
    private static ?\WeakMap $map = null;

    /** @return \WeakMap<\Dom\Element, array<string, mixed>> */
    private static function map(): \WeakMap
    {
        return self::$map ??= new \WeakMap();
    }

    /** @param array<string, mixed> $params */
    public static function set(\Dom\Element $element, array $params): void
    {
        self::map()[$element] = $params;
    }

    /** @return array<string, mixed> */
    public static function get(\Dom\Element $element): array
    {
        return self::map()[$element] ?? [];
    }
}
