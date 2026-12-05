<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Implemented by attribute pattern handlers. An instance handles every
 * pattern it was registered for and returns the resolved AttrSyntax.
 */
interface AttributePatternInterface
{
    /**
     * @param list<string> $parts the non-symbol segments extracted from the attribute name
     */
    public function syntax(string $pattern, string $rawName, string $rawValue, array $parts): AttrSyntax;
}
