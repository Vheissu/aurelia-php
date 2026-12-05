<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

enum KernelError: int
{
    case NoRegistrationForInterface = 1;
    case NoneResolverFound = 2;
    case CyclicDependency = 3;
    case NoFactory = 4;
    case InvalidResolverStrategy = 5;
    case UnableAutoRegister = 6;
    case ResourceAlreadyExists = 7;
    case UnableResolveKey = 8;
    case UnableJitNonConstructor = 9;
    case NoJitIntrinsicType = 10;
    case NullResolverFromRegister = 11;
    case NoJitInterface = 12;
    case NoInstanceProvided = 13;
    case NullUndefinedKey = 14;
    case NoConstructNativeFn = 15;
    case NoActiveContainerForResolve = 16;
    case InvalidNewInstanceOnInterface = 17;
    case EventAggregatorPublishInvalidEventName = 18;
    case EventAggregatorSubscribeInvalidEventName = 19;
    case FirstDefinedNoValue = 20;
    case InvalidModuleTransformInput = 21;
    case InvalidInjectUsage = 22;
    case ResourceKeyAlreadyRegistered = 23;
    case FactoryNotConstructableResolved = 24;
    case NotAFunction = 25;
}
