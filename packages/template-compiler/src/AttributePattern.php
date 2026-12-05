<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Marks a class as an attribute-pattern handler. The class must implement
 * AttributePatternInterface; it receives the matched pattern string so a
 * single class can serve several patterns.
 *
 * Example: #[AttributePattern('PART.foo:PART', '.:')]
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class AttributePattern
{
    public function __construct(
        public readonly string $pattern,
        public readonly string $symbols,
    ) {
    }
}
