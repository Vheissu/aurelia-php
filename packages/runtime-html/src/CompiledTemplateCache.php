<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * Process-level cache for compiled template definitions. The default is
 * in-memory; long-running servers can swap in a shared implementation via
 * `CompiledTemplateCache::class` registration.
 */
interface CompiledTemplateCache
{
    public function get(ElementComponentDefinition $definition): ?ElementComponentDefinition;

    public function set(ElementComponentDefinition $source, ElementComponentDefinition $compiled): ElementComponentDefinition;
}
