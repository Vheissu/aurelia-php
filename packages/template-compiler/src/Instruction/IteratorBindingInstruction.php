<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\ExpressionParser\Ast\ForOfStatement;
use Aurelia\TemplateCompiler\InstructionType;

final class IteratorBindingInstruction implements Instruction
{
    public readonly int $type;

    /**
     * @param list<MultiAttrInstruction> $props
     */
    public function __construct(
        public ForOfStatement|string|null $forOf,
        public string $to,
        public array $props = [],
    ) {
        $this->type = InstructionType::IteratorBinding;
    }
}
