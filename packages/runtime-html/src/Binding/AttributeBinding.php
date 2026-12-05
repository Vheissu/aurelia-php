<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\RuntimeHtml\Dom\DomWriter;

/**
 * `.attr`/`.class`/`.style` command bindings: writes to an HTML attribute
 * (with class/style merging semantics) rather than a DOM property.
 */
final class AttributeBinding extends Binding
{
    public function __construct(
        \Aurelia\RuntimeHtml\Controller $ownerController,
        \Aurelia\Kernel\Container $container,
        \Aurelia\ExpressionParser\Ast\Expression|string|null $sourceExpression,
        \Dom\Node $target,
        string $targetProperty,
        public readonly string $attr,
    ) {
        parent::__construct($ownerController, $container, $sourceExpression, $target, $targetProperty, \Aurelia\TemplateCompiler\BindingMode::toView);
    }

    protected function updateTarget(mixed $value): void
    {
        $target = $this->target;
        if (!$target instanceof \Dom\Element) {
            return;
        }
        match ($this->attr) {
            'class' => DomWriter::mergeClasses($target, $value),
            'style' => DomWriter::mergeStyles($target, $value),
            default => DomWriter::setAttributeValue($target, $this->attr, $value),
        };
    }
}
