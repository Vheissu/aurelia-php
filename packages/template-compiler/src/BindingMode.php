<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Binding modes, matching aurelia-core BindingMode values.
 */
final class BindingMode
{
    public const int oneTime = 1;
    public const int toView = 2;
    public const int fromView = 4;
    public const int twoWay = 6;
    public const int default = 0;

    /** @param int|string $mode */
    public static function normalize(int|string $mode): int
    {
        if (is_int($mode)) {
            return $mode;
        }
        return match ($mode) {
            'oneTime', 'one-time' => self::oneTime,
            'toView', 'to-view' => self::toView,
            'fromView', 'from-view' => self::fromView,
            'twoWay', 'two-way' => self::twoWay,
            default => self::default,
        };
    }
}
