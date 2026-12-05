<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\InstructionType;

final class SpreadElementPropBindingInstruction implements Instruction
{
    public readonly int $type;

    public function __construct(
        public Instruction $instruction,
    ) {
        $this->type = InstructionType::SpreadElementProp;
    }
}
