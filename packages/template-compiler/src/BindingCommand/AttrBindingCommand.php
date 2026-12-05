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
use function Aurelia\Kernel\camelCase;

final class AttrBindingCommand implements BindingCommandInterface
{
    public bool $ignoreAttr {
        get => true;
    }

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction
    {
        $attr = $info->attr;
        $value = $attr->rawValue === '' ? camelCase($attr->target) : $attr->rawValue;
        return new AttributeBindingInstruction(
            attr: $attr->target,
            from: $parser->parse($value, ExpressionType::IsProperty),
            to: $attr->target,
        );
    }
}
