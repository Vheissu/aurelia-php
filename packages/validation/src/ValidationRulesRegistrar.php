<?php

declare(strict_types=1);

namespace Aurelia\Validation;

/**
 * Ruleset metadata: per-class (static map) and per-object (WeakMap),
 * tagged by ruleset name (default `'__default'`).
 */
final class ValidationRulesRegistrar
{
    public const DEFAULT_RULESET_NAME = '__default';

    /** @var array<string, array<string, \ArrayObject<int, PropertyRule>>> */
    private static array $classRules = [];

    /** @var \WeakMap<object, array<string, \ArrayObject<int, PropertyRule>>>|null */
    private static ?\WeakMap $objectRules = null;

    /** @return \WeakMap<object, array<string, \ArrayObject<int, PropertyRule>>> */
    private static function objects(): \WeakMap
    {
        return self::$objectRules ??= new \WeakMap();
    }

    /** @param \ArrayObject<int, PropertyRule> $rules */
    public static function set(object|string $target, \ArrayObject $rules, ?string $tag = null): void
    {
        $tag ??= self::DEFAULT_RULESET_NAME;
        if (is_string($target)) {
            self::$classRules[$target][$tag] = $rules;
        } else {
            $map = self::objects()[$target] ?? [];
            $map[$tag] = $rules;
            self::objects()[$target] = $map;
        }
    }

    /** @return \ArrayObject<int, PropertyRule>|null */
    public static function get(object|string $target, ?string $tag = null): ?\ArrayObject
    {
        $tag ??= self::DEFAULT_RULESET_NAME;
        if (is_string($target)) {
            return self::$classRules[$target][$tag] ?? null;
        }
        return self::objects()[$target][$tag]
            ?? self::$classRules[$target::class][$tag]
            ?? null;
    }

    public static function unset(object|string $target, ?string $tag = null): void
    {
        if (is_string($target)) {
            if ($tag === null) {
                unset(self::$classRules[$target]);
            } else {
                unset(self::$classRules[$target][$tag]);
            }
            return;
        }
        $map = self::objects()[$target] ?? [];
        if ($tag === null) {
            $map = [];
        } else {
            unset($map[$tag]);
        }
        self::objects()[$target] = $map;
    }
}
