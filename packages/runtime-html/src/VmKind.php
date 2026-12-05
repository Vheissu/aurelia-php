<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

enum VmKind: string
{
    case CustomElement = 'customElement';
    case CustomAttribute = 'customAttribute';
    case SyntheticView = 'synthetic';
}
