<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\BindingCommand;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\BindingCommandInterface;
use Aurelia\TemplateCompiler\CommandBuildInfo;
use Aurelia\TemplateCompiler\Instruction\AttributeBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\Instruction;

final class StyleBindingCommand implements BindingCommandInterface
{
    public bool $ignoreAttr {
        get => true;
    }

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction
    {
        return new AttributeBindingInstruction(
            attr: 'style',
            from: $parser->parse($info->attr->rawValue, ExpressionType::IsProperty),
            to: $info->attr->target,
        );
    }
}
