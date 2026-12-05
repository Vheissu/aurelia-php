<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

enum AstKind: string
{
    case AccessThis = 'AccessThis';
    case AccessBoundary = 'AccessBoundary';
    case AccessScope = 'AccessScope';
    case ArrayLiteral = 'ArrayLiteral';
    case ObjectLiteral = 'ObjectLiteral';
    case PrimitiveLiteral = 'PrimitiveLiteral';
    case New = 'New';
    case Template = 'Template';
    case Unary = 'Unary';
    case CallScope = 'CallScope';
    case CallMember = 'CallMember';
    case CallFunction = 'CallFunction';
    case AccessMember = 'AccessMember';
    case AccessKeyed = 'AccessKeyed';
    case TaggedTemplate = 'TaggedTemplate';
    case Binary = 'Binary';
    case Conditional = 'Conditional';
    case Elvis = 'Elvis';
    case Assign = 'Assign';
    case ArrowFunction = 'ArrowFunction';
    case ValueConverter = 'ValueConverter';
    case BindingBehavior = 'BindingBehavior';
    case ArrayBindingPattern = 'ArrayBindingPattern';
    case ObjectBindingPattern = 'ObjectBindingPattern';
    case BindingIdentifier = 'BindingIdentifier';
    case ForOfStatement = 'ForOfStatement';
    case Interpolation = 'Interpolation';
    case ArrayDestructuring = 'ArrayDestructuring';
    case ObjectDestructuring = 'ObjectDestructuring';
    case DestructuringAssignmentLeaf = 'DestructuringAssignmentLeaf';
    case Custom = 'Custom';
}
