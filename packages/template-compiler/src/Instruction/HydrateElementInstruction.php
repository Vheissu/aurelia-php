<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\TemplateCompiler\AttrSyntax;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Aurelia\TemplateCompiler\InstructionType;

final class HydrateElementInstruction implements Instruction
{
    public readonly int $type;

    /**
     * @param ElementComponentDefinition|string $res
     * @param list<Instruction> $props
     * @param array<string, ElementComponentDefinition>|null $projections
     * @param list<AttrSyntax> $captures
     * @param array<string, mixed> $data
     */
    public function __construct(
        public ElementComponentDefinition|string $res,
        public array $props,
        public ?array $projections,
        public bool $containerless,
        public array $captures,
        public array $data = [],
    ) {
        $this->type = InstructionType::HydrateElement;
    }
}
