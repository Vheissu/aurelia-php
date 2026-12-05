<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

use Aurelia\Kernel\Container;

/**
 * Resolves custom element / custom attribute definitions and their
 * bindables against a container. runtime-html supplies the implementation
 * that looks up `au:resource:*` registrations.
 */
interface ResourceResolverInterface
{
    public function el(Container $container, string $name): ?ElementComponentDefinition;

    public function attr(Container $container, string $name): ?AttributeComponentDefinition;

    public function bindables(ComponentDefinition $def): BindablesInfo;

    /**
     * Make a compile-time dependency (local element definition, imported
     * definition or class) resolvable for the remainder of this compile —
     * aurelia-core registers local dep Types into the compile container.
     */
    public function registerLocalDependency(Container $container, mixed $dependency): void;
}
