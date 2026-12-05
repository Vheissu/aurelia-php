<?php

declare(strict_types=1);

namespace Aurelia\State;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\BindingCommand;
use Aurelia\TemplateCompiler\BindingCommandInterface;
use Aurelia\TemplateCompiler\CommandBuildInfo;
use Aurelia\TemplateCompiler\Instruction\Instruction;
use Aurelia\TemplateCompiler\Instruction\MultiAttrInstruction;

/**
 * `.dispatch` — event dispatches compile to a no-op instruction in the
 * SSR port (compiled + stripped: no DOM events fire server-side).
 */
#[BindingCommand(name: 'dispatch')]
final class DispatchBindingCommand implements BindingCommandInterface
{
    public bool $ignoreAttr {
        get => false;
    }

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction
    {
        return new MultiAttrInstruction($info->attr->rawValue, 'dispatch', 'dispatch');
    }
}
