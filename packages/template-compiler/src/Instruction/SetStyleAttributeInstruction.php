<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\InstructionType;

final class SetStyleAttributeInstruction implements Instruction
{
    public readonly int $type;

    public function __construct(
        public string $value,
    ) {
        $this->type = InstructionType::SetStyleAttribute;
    }
}
