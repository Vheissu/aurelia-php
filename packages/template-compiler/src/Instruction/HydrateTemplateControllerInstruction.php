<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\AttributeComponentDefinition;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Aurelia\TemplateCompiler\InstructionType;

final class HydrateTemplateControllerInstruction implements Instruction
{
    public readonly int $type;

    /**
     * @param AttributeComponentDefinition|string $res
     * @param list<Instruction> $props
     */
    public function __construct(
        public AttributeComponentDefinition|string $res,
        public ?ElementComponentDefinition $def,
        public array $props,
        public ?string $alias = null,
        public bool $linked = false,
    ) {
        $this->type = InstructionType::HydrateTemplateController;
    }
}
