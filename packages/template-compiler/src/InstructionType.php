<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Instruction type codes, mirroring aurelia-core template-compiler instructions.ts.
 */
final class InstructionType
{
    public const int HydrateElement = 0;
    public const int HydrateAttribute = 1;
    public const int HydrateTemplateController = 2;
    public const int HydrateLetElement = 3;

    public const int SetProperty = 10;
    public const int Interpolation = 11;
    public const int PropertyBinding = 12;
    public const int LetBinding = 13;
    public const int RefBinding = 14;
    public const int IteratorBinding = 15;
    public const int MultiAttr = 16;

    public const int TextBinding = 30;
    public const int ListenerBinding = 31;
    public const int AttributeBinding = 32;
    public const int StylePropertyBinding = 33;
    public const int SetAttribute = 34;
    public const int SetClassAttribute = 35;
    public const int SetStyleAttribute = 36;

    public const int SpreadTransferedBinding = 50;
    public const int SpreadElementProp = 51;
    public const int SpreadValueBinding = 52;
}
