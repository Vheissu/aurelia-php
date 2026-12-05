<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

/** @internal Char codes used by the scanner. */
final class Char
{
    public const int Null           = 0x00;
    public const int Backspace      = 0x08;
    public const int Tab            = 0x09;
    public const int LineFeed       = 0x0A;
    public const int VerticalTab    = 0x0B;
    public const int FormFeed       = 0x0C;
    public const int CarriageReturn = 0x0D;
    public const int Space          = 0x20;
    public const int Exclamation    = 0x21;
    public const int DoubleQuote    = 0x22;
    public const int Dollar         = 0x24;
    public const int Percent        = 0x25;
    public const int Ampersand      = 0x26;
    public const int SingleQuote    = 0x27;
    public const int OpenParen      = 0x28;
    public const int CloseParen     = 0x29;
    public const int Asterisk       = 0x2A;
    public const int Plus           = 0x2B;
    public const int Comma          = 0x2C;
    public const int Minus          = 0x2D;
    public const int Dot            = 0x2E;
    public const int Slash          = 0x2F;
    public const int Semicolon      = 0x3B;
    public const int Colon          = 0x3A;
    public const int LessThan       = 0x3C;
    public const int Equals         = 0x3D;
    public const int GreaterThan    = 0x3E;
    public const int Question       = 0x3F;
    public const int OpenBracket    = 0x5B;
    public const int Backslash      = 0x5C;
    public const int CloseBracket   = 0x5D;
    public const int Underscore     = 0x5F;
    public const int Backtick       = 0x60;
    public const int OpenBrace      = 0x7B;
    public const int Bar            = 0x7C;
    public const int CloseBrace     = 0x7D;
    public const int Zero   = 0x30;
    public const int Nine   = 0x39;
    public const int LowerB = 0x62;
    public const int LowerF = 0x66;
    public const int LowerN = 0x6E;
    public const int LowerR = 0x72;
    public const int LowerT = 0x74;
    public const int LowerV = 0x76;
    /** Returned by charCodeAt past the end of the input; stands in for NaN. */
    public const int Invalid = -1;

    public static function unescapeCode(int $code): int
    {
        return match ($code) {
            self::LowerB => self::Backspace,
            self::LowerT => self::Tab,
            self::LowerN => self::LineFeed,
            self::LowerV => self::VerticalTab,
            self::LowerF => self::FormFeed,
            self::LowerR => self::CarriageReturn,
            self::DoubleQuote => self::DoubleQuote,
            self::SingleQuote => self::SingleQuote,
            self::Backslash => self::Backslash,
            default => $code,
        };
    }

    public static function chr(int $code): string
    {
        return $code < 0 ? '' : mb_chr($code, 'UTF-8');
    }
}
