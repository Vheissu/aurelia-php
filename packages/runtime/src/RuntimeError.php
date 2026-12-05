<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

enum RuntimeError: int
{
    case MethodNotImplemented = 99;

    case AstBehaviorNotFound = 101;
    case AstBehaviorDuplicated = 102;
    case AstConverterNotFound = 103;
    case AstHostNotFound = 105;
    case AstNoAssignHost = 106;
    case AstNotAFunction = 107;
    case AstUnknownBinaryOperator = 108;
    case AstUnknownUnaryOperator = 109;
    case AstTaggedNotAFunction = 110;
    case AstNameIsNotAFunction = 111;
    case AstDestructNull = 112;
    case AstIncrementInfiniteLoop = 113;
    case AstNullishMemberAccess = 114;
    case AstNullishKeyedAccess = 115;
    case AstNullishAssignment = 116;
    case AstTrackDecoratorNotAMethod = 117;
    case AstNonPublicMemberAccess = 118;
    case AstNotStringable = 119;
    case AstInvalidOperandTypes = 120;
    case AstScalarHasNoMethods = 121;
    case AstLengthNotSupported = 122;

    case NullScope = 203;
    case CreateScopeWithNullContext = 204;
}
