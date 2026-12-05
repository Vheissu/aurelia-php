<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * String case conversions matching kernel/src/functions.ts: non-alphanumeric
 * characters are treated as separators, and an upper→lower boundary also splits
 * ("UAFoo" -> "UA Foo", "uaFOO" -> "ua FOO"). Results are cached.
 */
final class Str
{
    private const NONE = 0;
    private const UPPER = 1;
    private const LOWER = 2;
    private const DIGIT = 3;

    /** @var array<string, string> */
    private static array $camelCache = [];
    /** @var array<string, string> */
    private static array $pascalCache = [];
    /** @var array<string, string> */
    private static array $kebabCache = [];

    public static function camelCase(string $input): string
    {
        return self::$camelCache[$input] ??= self::baseCase(
            $input,
            static fn (string $char, bool $sep): string => $sep ? mb_strtoupper($char) : mb_strtolower($char),
        );
    }

    public static function pascalCase(string $input): string
    {
        return self::$pascalCache[$input] ??= (static function (string $input): string {
            $output = self::camelCase($input);
            if ($output !== '') {
                $output = mb_strtoupper(mb_substr($output, 0, 1)) . mb_substr($output, 1);
            }
            return $output;
        })($input);
    }

    public static function kebabCase(string $input): string
    {
        return self::$kebabCache[$input] ??= self::baseCase(
            $input,
            static fn (string $char, bool $sep): string => $sep ? '-' . mb_strtolower($char) : mb_strtolower($char),
        );
    }

    /** @param \Closure(string, bool): string $cb */
    private static function baseCase(string $input, \Closure $cb): string
    {
        $chars = mb_str_split($input);
        $len = count($chars);
        if ($len === 0) {
            return $input;
        }

        $sep = false;
        $output = '';

        $prevKind = self::NONE;
        $nextChar = $chars[0];
        $nextKind = self::charKind($nextChar);

        for ($i = 0; $i < $len; ++$i) {
            $prevKind = $curKind ?? self::NONE;

            $curChar = $nextChar;
            $curKind = $nextKind;

            $nextChar = $chars[$i + 1] ?? '';
            $nextKind = self::charKind($nextChar);

            if ($curKind === self::NONE) {
                if ($output !== '') {
                    // Only set sep to true if it's not at the beginning of output.
                    $sep = true;
                }
            } else {
                if (!$sep && $output !== '' && $curKind === self::UPPER) {
                    $sep = $prevKind === self::LOWER || $nextKind === self::LOWER;
                }

                $output .= $cb($curChar, $sep);
                $sep = false;
            }
        }

        return $output;
    }

    private static function charKind(string $char): int
    {
        if ($char === '') {
            return self::NONE;
        }
        if (mb_strtoupper($char) !== $char) {
            return self::LOWER;
        }
        if (mb_strtolower($char) !== $char) {
            return self::UPPER;
        }
        if ($char >= '0' && $char <= '9') {
            return self::DIGIT;
        }
        return self::NONE;
    }
}
