<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/** @internal port of the TS `const enum SegmentKind` */
final class SegmentKind
{
    public const int Residue = 1;   // default residue segment registration
    public const int Star = 2;
    public const int Dynamic = 3;
    public const int Static = 4;
}
