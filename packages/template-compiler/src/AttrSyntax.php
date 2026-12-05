<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * The result of parsing an attribute name/value pair through the
 * attribute-pattern machinery: `foo.bind="expr"` -> target `foo`, command `bind`.
 */
final class AttrSyntax
{
    /**
     * @param list<string>|null $parts
     */
    public function __construct(
        public readonly string $rawName,
        public readonly string $rawValue,
        public readonly string $target,
        public readonly ?string $command,
        public readonly ?array $parts = null,
    ) {
    }
}
