<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\InstructionType;

final class MultiAttrInstruction implements Instruction
{
    public readonly int $type;

    public function __construct(
        public string $value,
        public string $to,
        public ?string $command,
    ) {
        $this->type = InstructionType::MultiAttr;
    }
}
