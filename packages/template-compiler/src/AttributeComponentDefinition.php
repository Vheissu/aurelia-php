<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * A custom attribute definition. Template controllers are attributes with
 * `isTemplateController` set; `linkTarget` chains one controller to a sibling
 * (e.g. `else` -> `if`, `case` -> `switch`).
 */
final class AttributeComponentDefinition extends ComponentDefinition
{
    public const string TYPE = 'custom-attribute';

    public function __construct(
        string $name,
        ?string $type = null,
        array $bindables = [],
        array $aliases = [],
        array $dependencies = [],
        public bool $isTemplateController = false,
        public bool $noMultiBindings = false,
        public string $defaultProperty = 'value',
        public ?string $linkTarget = null,
    ) {
        parent::__construct($name, $type, $bindables, $aliases, $dependencies);
    }

    /**
     * The primary bindable: the one receiving `my-attr="literal"` values.
     */
    public function primaryBindable(): ?BindableDefinition
    {
        foreach ($this->bindables as $bindable) {
            if ($bindable->primary) {
                return $bindable;
            }
        }
        return $this->bindables[$this->defaultProperty] ?? null;
    }
}
