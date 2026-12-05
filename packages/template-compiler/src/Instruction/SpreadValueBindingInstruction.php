<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\InstructionType;

final class SpreadValueBindingInstruction implements Instruction
{
    public readonly int $type;

    public function __construct(
        public string $target,
        public string $from,
    ) {
        $this->type = InstructionType::SpreadValueBinding;
    }
}
