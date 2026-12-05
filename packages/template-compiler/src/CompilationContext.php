<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\Kernel\Container;

/**
 * Per-template compilation state, mirroring CompilationContext in
 * aurelia-core. Root contexts resolve services from the container; child
 * contexts (TC templates, projections) inherit them.
 * @internal
 */
final class CompilationContext
{
    public readonly self $root;
    public readonly ?self $parent;
    public readonly ElementComponentDefinition $def;

    /** @var list<list<Instruction\Instruction>> */
    public array $rows = [];

    /** @var list<mixed> extra dependencies discovered while compiling (local elements, imports) */
    public array $deps = [];

    public bool $hasSlot = false;

    public function __construct(
        ElementComponentDefinition $definition,
        public readonly Container $container,
        ?self $parent,
        ?self $root,
        public readonly ExpressionParser $exprParser,
        public readonly AttributeParser $attrParser,
        public readonly AttrMapperInterface $attrMapper,
        public readonly ResourceResolverInterface $resourceResolver,
        public readonly BindingCommandRegistry $commandRegistry,
        public readonly TemplateFactory $factory,
    ) {
        $this->def = $definition;
        $this->parent = $parent;
        $this->root = $root ?? $this;
    }

    /**
     * @param list<list<Instruction\Instruction>>|null $instructions
     */
    public function createChild(?array $instructions = null): self
    {
        $child = new self(
            $this->def,
            $this->container,
            $this,
            $this->root,
            $this->exprParser,
            $this->attrParser,
            $this->attrMapper,
            $this->resourceResolver,
            $this->commandRegistry,
            $this->factory,
        );
        if ($instructions !== null) {
            $child->rows = $instructions;
        }
        return $child;
    }

    public function text(string $text): \Dom\Text
    {
        return $this->factory->document()->createTextNode($text);
    }

    public function comment(string $text): \Dom\Comment
    {
        return $this->factory->document()->createComment($text);
    }

    /** An `<!--au-->` marker comment; the target node is its next sibling. */
    public function marker(): \Dom\Comment
    {
        return $this->comment('au');
    }

    public function findElement(string $name): ?ElementComponentDefinition
    {
        return $this->resourceResolver->el($this->container, $name);
    }

    public function findAttr(string $name): ?AttributeComponentDefinition
    {
        return $this->resourceResolver->attr($this->container, $name);
    }

    public function getBindables(ComponentDefinition $def): BindablesInfo
    {
        return $this->resourceResolver->bindables($def);
    }

    public function getCommand(AttrSyntax $syntax): ?BindingCommandInterface
    {
        if ($syntax->command === null) {
            return null;
        }
        return $this->commandRegistry->get($this->container, $syntax->command);
    }
}
