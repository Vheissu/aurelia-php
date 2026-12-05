<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Bindable lookup for a definition: `attrs` keyed by kebab-case attribute
 * name, `bindables` keyed by property name, `primary` for custom attributes.
 */
final class BindablesInfo
{
    /**
     * @param array<string, BindableDefinition> $attrs
     * @param array<string, BindableDefinition> $bindables
     */
    public function __construct(
        public readonly array $attrs,
        public readonly array $bindables,
        public readonly ?BindableDefinition $primary,
    ) {
    }

    public static function forElement(ElementComponentDefinition $def): self
    {
        $attrs = [];
        foreach ($def->bindables as $name => $bindable) {
            $attrs[$bindable->attribute] = $bindable;
        }
        return new self($attrs, $def->bindables, null);
    }

    public static function forAttribute(AttributeComponentDefinition $def): self
    {
        $attrs = [];
        foreach ($def->bindables as $name => $bindable) {
            $attrs[$bindable->attribute] = $bindable;
        }
        return new self($attrs, $def->bindables, $def->primaryBindable());
    }
}
