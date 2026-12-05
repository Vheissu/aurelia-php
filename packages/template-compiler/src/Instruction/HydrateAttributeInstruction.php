<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\AttributeComponentDefinition;
use Aurelia\TemplateCompiler\InstructionType;

final class HydrateAttributeInstruction implements Instruction
{
    public readonly int $type;

    /**
     * @param AttributeComponentDefinition|string $res
     * @param list<Instruction> $props
     */
    public function __construct(
        public AttributeComponentDefinition|string $res,
        public ?string $alias,
        public array $props,
    ) {
        $this->type = InstructionType::HydrateAttribute;
    }
}
