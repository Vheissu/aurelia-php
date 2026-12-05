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
use Aurelia\TemplateCompiler\TemplateCompilerError;
use Aurelia\TemplateCompiler\TemplateCompilerException;

final class ClassBindingCommand implements BindingCommandInterface
{
    public bool $ignoreAttr {
        get => true;
    }

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction
    {
        $target = $info->attr->target;
        if (str_contains($target, ',')) {
            $classes = array_filter(explode(',', $target), static fn (string $c) => $c !== '');
            if ($classes === []) {
                throw TemplateCompilerException::create(TemplateCompilerError::InvalidClassBindingSyntax);
            }
            $target = implode(' ', $classes);
        }
        return new AttributeBindingInstruction(
            attr: 'class',
            from: $parser->parse($info->attr->rawValue, ExpressionType::IsProperty),
            to: $target,
        );
    }
}
