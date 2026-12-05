<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\TemplateCompiler\InstructionType;

final class TextBindingInstruction implements Instruction
{
    public readonly int $type;

    public function __construct(
        public Expression|string|null $from,
    ) {
        $this->type = InstructionType::TextBinding;
    }
}
