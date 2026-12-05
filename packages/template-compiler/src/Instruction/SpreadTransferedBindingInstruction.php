<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\InstructionType;

final class SpreadTransferedBindingInstruction implements Instruction
{
    public readonly int $type;

    public function __construct()
    {
        $this->type = InstructionType::SpreadTransferedBinding;
    }
}
