<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\TemplateCompiler\AttributePattern;
use Aurelia\TemplateCompiler\AttributePatternInterface;
use Aurelia\TemplateCompiler\AttrSyntax;

/**
 * `catch="name"` inside a `promise` — the bare attribute means
 * `catch.from-view="name"` (ports RejectedAttributePattern).
 */
#[AttributePattern('catch', '')]
final class RejectedAttributePattern implements AttributePatternInterface
{
    public function syntax(string $pattern, string $rawName, string $rawValue, array $parts): AttrSyntax
    {
        return new AttrSyntax($rawName, $rawValue, 'catch', 'from-view');
    }
}
