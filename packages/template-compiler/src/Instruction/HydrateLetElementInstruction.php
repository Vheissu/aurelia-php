<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\InstructionType;

final class HydrateLetElementInstruction implements Instruction
{
    public readonly int $type;

    /**
     * @param list<LetBindingInstruction> $instructions
     */
    public function __construct(
        public array $instructions,
        public bool $toBindingContext,
    ) {
        $this->type = InstructionType::HydrateLetElement;
    }
}
