<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * A single attribute pattern definition: `PART.PART` with symbols `.`
 * matches `foo.bar` and produces parts `['foo', 'bar']`.
 */
final class AttributePatternDefinition
{
    public function __construct(
        public readonly string $pattern,
        public readonly string $symbols,
    ) {
    }
}
