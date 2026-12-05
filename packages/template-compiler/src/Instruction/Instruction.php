<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

/**
 * Marker interface implemented by every compiled instruction.
 */
interface Instruction
{
    /**
     * @see \Aurelia\TemplateCompiler\InstructionType
     */
    public int $type { get; }
}
