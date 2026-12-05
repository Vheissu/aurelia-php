<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * Default process-level template cache: WeakMap keyed by the source
 * definition object (uncompiled defs are stable per class+name).
 */
final class InMemoryCompiledTemplateCache implements CompiledTemplateCache
{
    /** @var \WeakMap<ElementComponentDefinition, ElementComponentDefinition> */
    private \WeakMap $map;

    public function __construct()
    {
        /** @var \WeakMap<ElementComponentDefinition, ElementComponentDefinition> $map */
        $map = new \WeakMap();
        $this->map = $map;
    }

    public function get(ElementComponentDefinition $definition): ?ElementComponentDefinition
    {
        return $this->map[$definition] ?? null;
    }

    public function set(ElementComponentDefinition $source, ElementComponentDefinition $compiled): ElementComponentDefinition
    {
        $this->map[$source] = $compiled;
        return $compiled;
    }
}
