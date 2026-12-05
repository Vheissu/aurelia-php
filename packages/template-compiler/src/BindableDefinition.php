<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

use function Aurelia\Kernel\kebabCase;

/**
 * A declared bindable property on a component definition.
 */
final class BindableDefinition
{
    /**
     * @param callable(mixed): mixed|null $set value coercion applied on assignment
     */
    public function __construct(
        public readonly string $name,
        public readonly string $attribute,
        public readonly int $mode = BindingMode::toView,
        public readonly mixed $set = null,
        public readonly bool $primary = false,
        public readonly ?string $callback = null,
    ) {
    }

    /**
     * @param array{attribute?: string|null, mode?: int|string|null, set?: callable|null, primary?: bool, callback?: string} $def
     */
    public static function create(string $prop, array $def = []): self
    {
        return new self(
            name: $prop,
            attribute: $def['attribute'] ?? kebabCase($prop),
            mode: BindingMode::normalize($def['mode'] ?? BindingMode::toView),
            set: $def['set'] ?? null,
            primary: $def['primary'] ?? false,
            callback: $def['callback'] ?? null,
        );
    }

    /**
     * Coerce an incoming value through the `set` hook, if any.
     */
    public function coerce(mixed $value): mixed
    {
        return $this->set !== null ? ($this->set)($value) : $value;
    }
}
