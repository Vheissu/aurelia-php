<?php

declare(strict_types=1);

namespace Aurelia\State;

use Aurelia\ExpressionParser\Ast\BindingBehaviorExpression;
use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\BindingCommand;
use Aurelia\TemplateCompiler\BindingCommandInterface;
use Aurelia\TemplateCompiler\BindingMode;
use Aurelia\TemplateCompiler\CommandBuildInfo;
use Aurelia\TemplateCompiler\Instruction\Instruction;
use Aurelia\TemplateCompiler\Instruction\PropertyBindingInstruction;

/**
 * `.state` — `foo.state="expr"` evaluates `expr` against the store's
 * state, compiled as an `& state` behavior application.
 */
#[BindingCommand(name: 'state')]
final class StateBindingCommand implements BindingCommandInterface
{
    public bool $ignoreAttr {
        get => false;
    }

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction
    {
        $attr = $info->attr;
        $expr = $parser->parse($attr->rawValue, ExpressionType::IsProperty)
            ?? throw new \LogicException("AUR0901: could not parse state binding expression");
        return new PropertyBindingInstruction(
            from: new BindingBehaviorExpression($expr, 'state', []),
            to: $mapper->map($info->node, $attr->target) ?? $attr->target,
            mode: BindingMode::toView,
        );
    }
}
