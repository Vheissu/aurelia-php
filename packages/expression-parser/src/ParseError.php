<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

enum ParseError: int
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

    case InvalidStart = 151;
    case NoSpread = 152;
    case ExpectedIdentifier = 153;
    case InvalidMemberExpr = 154;
    case UnexpectedEnd = 155;
    case UnconsumedToken = 156;
    case InvalidEmpty = 157;
    case LhsNotAssignable = 158;
    case ExpectedConverterIdentifier = 159;
    case ExpectedBehaviorIdentifier = 160;
    case UnexpectedKeywordOf = 161;
    case UnexpectedKeywordImport = 162;
    case InvalidIdentifierInForOf = 163;
    case InvalidIdentifierObjectLiteralKey = 164;
    case UnterminatedString = 165;
    case UnterminatedTemplateString = 166;
    case MissingExpectedToken = 167;
    case UnexpectedCharacter = 168;
    case UnexpectedTokenDestructuring = 170;
    case UnexpectedTokenOptionalChain = 171;
    case InvalidTagInOptionalChain = 172;
    case InvalidArrowParams = 173;
    case NoArrowParamDefaultValue = 174;
    case NoArrowParamDestructuring = 175;
    case RestMustBeLast = 176;
    case UnsupportedObjectBindingPattern = 177;
    case NoArrowFnBody = 178;
    case UnexpectedDoubleDot = 179;
    case NewKeywordNotSupported = 180;
    case VoidKeywordNotSupported = 181;
}
