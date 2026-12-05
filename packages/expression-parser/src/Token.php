<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

/**
 * Token bit values, identical to the TS parser. Layout:
 * [flags:8][keyword:1][precedence:4][type:6] packed into a single int.
 * @internal
 */
final class Token
{
    public const int EOF                     = 0b1100000000000_0000_000000;
    public const int ExpressionTerminal      = 0b1000000000000_0000_000000;
    public const int AccessScopeTerminal     = 0b0100000000000_0000_000000;
    public const int ClosingToken            = 0b0010000000000_0000_000000;
    public const int OpeningToken            = 0b0001000000000_0000_000000;
    public const int BinaryOp                = 0b0000100000000_0000_000000;
    public const int UnaryOp                 = 0b0000010000000_0000_000000;
    public const int LeftHandSide            = 0b0000001000000_0000_000000;
    public const int StringOrNumericLiteral  = 0b0000000110000_0000_000000;
    public const int NumericLiteral          = 0b0000000100000_0000_000000;
    public const int StringLiteral           = 0b0000000010000_0000_000000;
    public const int IdentifierName          = 0b0000000001100_0000_000000;
    public const int Identifier              = 0b0000000000100_0000_000000;
    public const int Contextual              = 0b0000000000010_0000_000000;
    public const int OptionalSuffix          = 0b0000000001101_0000_000000;
    public const int Precedence              = 0b0000000000000_1111_000000;
    public const int Type                    = 0b0000000000000_0000_111111;
    public const int FalseKeyword            = 0b0000000001000_0000_000000;
    public const int TrueKeyword             = 0b0000000001000_0000_000001;
    public const int NullKeyword             = 0b0000000001000_0000_000010;
    public const int UndefinedKeyword        = 0b0000000001000_0000_000011;
    public const int NewKeyword              = 0b0000000001000_0000_000100;
    public const int ThisScope               = 0b0000000001100_0000_000101;
    public const int AccessBoundary          = 0b0000000001100_0000_000110;
    public const int ParentScope             = 0b0000000001100_0000_001000;
    public const int OpenParen               = 0b0101001000001_0000_001001;
    public const int OpenBrace               = 0b0001000000000_0000_001010;
    public const int Dot                     = 0b0000001000000_0000_001011;
    public const int DotDot                  = 0b0000000000000_0000_001100;
    public const int DotDotDot               = 0b0000000000000_0000_001101;
    public const int QuestionDot             = 0b0100001000000_0000_001110;
    public const int CloseBrace              = 0b1110000000000_0000_001111;
    public const int CloseParen              = 0b1110000000000_0000_010000;
    public const int Comma                   = 0b1100000000000_0000_010011;
    public const int OpenBracket             = 0b0101001000001_0000_010100;
    public const int CloseBracket            = 0b1110000000000_0000_010101;
    public const int Colon                   = 0b1100000000000_0000_010110;
    public const int Semicolon               = 0b1100000000000_0000_010111;
    public const int Question                = 0b1100000000000_0000_011000;
    public const int Ampersand               = 0b1100000000000_0000_011001;
    public const int Bar                     = 0b1100000000000_0000_011010;
    public const int QuestionQuestion        = 0b1100100000000_0010_011011;
    public const int BarBar                  = 0b1100100000000_0011_011100;
    public const int AmpersandAmpersand      = 0b1100100000000_0100_011101;
    public const int EqualsEquals            = 0b1100100000000_0101_011110;
    public const int ExclamationEquals       = 0b1100100000000_0101_011111;
    public const int EqualsEqualsEquals      = 0b1100100000000_0101_100000;
    public const int ExclamationEqualsEquals = 0b1100100000000_0101_100001;
    public const int LessThan                = 0b1100100000000_0110_100010;
    public const int GreaterThan             = 0b1100100000000_0110_100011;
    public const int LessThanEquals          = 0b1100100000000_0110_100100;
    public const int GreaterThanEquals       = 0b1100100000000_0110_100101;
    public const int InKeyword               = 0b1100100001000_0110_100110;
    public const int InstanceOfKeyword       = 0b1100100001000_0110_100111;
    public const int Plus                    = 0b0100110000000_0111_101000;
    public const int Minus                   = 0b0100110000000_0111_101001;
    public const int TypeofKeyword           = 0b0000010001000_0000_101010;
    public const int VoidKeyword             = 0b0000010001000_0000_101011;
    public const int Asterisk                = 0b1100100000000_1000_101100;
    public const int Percent                 = 0b1100100000000_1000_101101;
    public const int Slash                   = 0b1100100000000_1000_101110;
    public const int AsteriskAsterisk        = 0b1100100000000_1001_101111;
    public const int Equals                  = 0b1000000000000_0000_110000;
    public const int Exclamation             = 0b0000010000000_0000_110001;
    public const int TemplateTail            = 0b0100001000001_0000_110010;
    public const int TemplateContinuation    = 0b0100001000001_0000_110011;
    public const int OfKeyword               = 0b1000000001010_0000_110100;
    public const int Arrow                   = 0b0000000000000_0000_110101;
    public const int PlusEquals              = 0b1000000000000_0000_110110;
    public const int MinusEquals             = 0b1000000000000_0000_110111;
    public const int AsteriskEquals          = 0b1000000000000_0000_111000;
    public const int SlashEquals             = 0b1000000000000_0000_111001;
    public const int PlusPlus                = 0b0100010000000_0000_111010;
    public const int MinusMinus              = 0b0100010000000_0000_111011;
}
