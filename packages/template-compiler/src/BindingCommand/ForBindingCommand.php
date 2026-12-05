<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler\BindingCommand;

use Aurelia\ExpressionParser\Ast\ForOfStatement;
use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\AttributeParser;
use Aurelia\TemplateCompiler\BindingCommandInterface;
use Aurelia\TemplateCompiler\CommandBuildInfo;
use Aurelia\TemplateCompiler\Instruction\Instruction;
use Aurelia\TemplateCompiler\Instruction\IteratorBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\MultiAttrInstruction;
use function Aurelia\Kernel\camelCase;

final class ForBindingCommand implements BindingCommandInterface
{
    public bool $ignoreAttr {
        get => false;
    }

    public function __construct(
        private readonly AttributeParser $attrParser,
    ) {
    }

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction
    {
        $target = $info->bindable === null ? camelCase($info->attr->target) : $info->bindable->name;
        $forOf = $parser->parse($info->attr->rawValue, ExpressionType::IsIterator);
        $props = [];

        if ($forOf instanceof ForOfStatement && $forOf->semiIdx > -1) {
            $attrsString = substr($info->attr->rawValue, $forOf->semiIdx + 1);
            foreach (explode(';', $attrsString) as $attrPart) {
                $colonIdx = strpos($attrPart, ':');
                if ($colonIdx !== false) {
                    $attrName = trim(substr($attrPart, 0, $colonIdx));
                    $attrValue = trim(substr($attrPart, $colonIdx + 1));
                    $attrSyntax = $this->attrParser->parse($attrName, $attrValue);
                    $props[] = new MultiAttrInstruction($attrValue, $attrSyntax->target, $attrSyntax->command);
                }
            }
        }

        if (!$forOf instanceof ForOfStatement) {
            $forOf = null;
        }
        return new IteratorBindingInstruction($forOf, $target, $props);
    }
}
