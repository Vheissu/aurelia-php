<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Everything a binding command needs to build its instruction:
 * the host node, the parsed attribute, and (when the attribute targets a
 * component bindable) the bindable + owning definition.
 */
final class CommandBuildInfo
{
    public function __construct(
        public readonly \Dom\Element $node,
        public readonly AttrSyntax $attr,
        public readonly ?BindableDefinition $bindable,
        public readonly ComponentDefinition|null $def,
    ) {
    }
}
