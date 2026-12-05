<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\BindingCommand;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\BindingCommandInterface;
use Aurelia\TemplateCompiler\CommandBuildInfo;
use Aurelia\TemplateCompiler\Instruction\Instruction;
use Aurelia\TemplateCompiler\Instruction\SpreadValueBindingInstruction;

final class SpreadValueBindingCommand implements BindingCommandInterface
{
    public bool $ignoreAttr {
        get => false;
    }

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction
    {
        return new SpreadValueBindingInstruction(
            target: $info->attr->target,
            from: $info->attr->rawValue,
        );
    }
}
