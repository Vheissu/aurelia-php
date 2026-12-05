<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/** @internal */
enum ResolverStrategy: int
{
    case Instance = 0;
    case Singleton = 1;
    case Transient = 2;
    case Callback = 3;
    case ArrayStrategy = 4;
    case Alias = 5;
}
