<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\InstructionType;

final class SetAttributeInstruction implements Instruction
{
    public readonly int $type;

    public function __construct(
        public mixed $value,
        public string $to,
    ) {
        $this->type = InstructionType::SetAttribute;
    }
}
