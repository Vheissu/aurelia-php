<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\BindingCommand;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\BindingCommandInterface;
use Aurelia\TemplateCompiler\BindingMode;
use Aurelia\TemplateCompiler\CommandBuildInfo;
use Aurelia\TemplateCompiler\Instruction\Instruction;
use Aurelia\TemplateCompiler\Instruction\PropertyBindingInstruction;
use function Aurelia\Kernel\camelCase;

/**
 * Shared implementation for one-time/to-view/from-view/two-way/bind commands.
 */
abstract class BasePropertyCommand implements BindingCommandInterface
{
    public bool $ignoreAttr {
        get => false;
    }

    abstract protected function mode(CommandBuildInfo $info, AttrMapperInterface $mapper): int;

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction
    {
        $attr = $info->attr;
        $value = $attr->rawValue === '' ? camelCase($attr->target) : $attr->rawValue;
        if ($info->bindable === null) {
            $target = $mapper->map($info->node, $attr->target) ?? camelCase($attr->target);
        } else {
            $target = $info->bindable->name;
        }
        return new PropertyBindingInstruction(
            from: $parser->parse($value, ExpressionType::IsProperty),
            to: $target,
            mode: $this->mode($info, $mapper),
        );
    }
}
