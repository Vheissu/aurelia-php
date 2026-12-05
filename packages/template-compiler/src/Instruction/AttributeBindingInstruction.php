<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\TemplateCompiler\InstructionType;

final class AttributeBindingInstruction implements Instruction
{
    public readonly int $type;

    public function __construct(
        public string $attr,
        public Expression|string|null $from,
        public string $to,
    ) {
        $this->type = InstructionType::AttributeBinding;
    }
}
