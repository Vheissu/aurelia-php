<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

/** @internal */
enum Precedence: int
{
    case Variadic           = 0b0000_111101;
    case Assign             = 0b0000_111110;
    case Conditional        = 0b0000_111111;
    case Assignment         = 0b0001_000000;
    case NullishCoalescing  = 0b0010_000000;
    case LogicalOR          = 0b0011_000000;
    case LogicalAND         = 0b0100_000000;
    case Equality           = 0b0101_000000;
    case Relational         = 0b0110_000000;
    case Additive           = 0b0111_000000;
    case Multiplicative     = 0b1000_000000;
    case Exponentiation     = 0b1001_000000;
    case Binary             = 0b1001_000001;
    case Member             = 0b1001_000010;
    case LeftHandSide       = 0b1001_000011;
    case Primary            = 0b1001_000100;
    case Unary              = 0b1001_000101;
}
