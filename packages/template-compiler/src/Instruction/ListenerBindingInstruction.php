<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\Instruction;

use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\TemplateCompiler\InstructionType;

final class ListenerBindingInstruction implements Instruction
{
    public readonly int $type;

    public function __construct(
        public Expression|string|null $from,
        public string $to,
        public bool $capture,
        public ?string $modifier = null,
    ) {
        $this->type = InstructionType::ListenerBinding;
    }
}
