<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\TemplateCompiler\Instruction\Instruction;

/**
 * A binding command (`.bind`, `.trigger`, `.for`, ...). When `ignoreAttr`
 * is true the command takes over compilation of the whole attribute.
 */
interface BindingCommandInterface
{
    public bool $ignoreAttr { get; }

    public function build(CommandBuildInfo $info, ExpressionParser $parser, AttrMapperInterface $mapper): Instruction;
}
