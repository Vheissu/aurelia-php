<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\TemplateCompiler\AttributePattern;
use Aurelia\TemplateCompiler\AttributePatternInterface;
use Aurelia\TemplateCompiler\AttrSyntax;

/**
 * `then="name"` inside a `promise` — the bare attribute means
 * `then.from-view="name"` (ports FulfilledAttributePattern).
 */
#[AttributePattern('then', '')]
final class FulfilledAttributePattern implements AttributePatternInterface
{
    public function syntax(string $pattern, string $rawName, string $rawValue, array $parts): AttrSyntax
    {
        return new AttrSyntax($rawName, $rawValue, 'then', 'from-view');
    }
}
