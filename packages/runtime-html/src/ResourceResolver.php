<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\Kernel\Container;
use Aurelia\TemplateCompiler\AttributeComponentDefinition;
use Aurelia\TemplateCompiler\BindablesInfo;
use Aurelia\TemplateCompiler\ComponentDefinition;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Aurelia\TemplateCompiler\ResourceResolverInterface;

/**
 * Resolves component definitions and bindables through the container's
 * `au:resource:*` registrations — the PHP equivalent of aurelia-core's
 * `IResourceResolver`.
 */
final class ResourceResolver implements ResourceResolverInterface
{
    /**
     * @var \WeakMap<ComponentDefinition, BindablesInfo>
     */
    private \WeakMap $bindablesCache;

    public function __construct()
    {
        /** @var \WeakMap<ComponentDefinition, BindablesInfo> $cache */
        $cache = new \WeakMap();
        $this->bindablesCache = $cache;
    }

    public function el(Container $container, string $name): ?ElementComponentDefinition
    {
        $key = Resources::ELEMENT_DEF_PREFIX . $name;
        if ($container->has($key, true)) {
            /** @var ElementComponentDefinition */
            return $container->get($key);
        }
        $type = $container->find(ElementComponentDefinition::TYPE, $name);
        if (is_string($type) && class_exists($type)) {
            return Definitions::elementDefinition($type);
        }
        return null;
    }

    public function attr(Container $container, string $name): ?AttributeComponentDefinition
    {
        $key = Resources::ATTRIBUTE_DEF_PREFIX . $name;
        if ($container->has($key, true)) {
            /** @var AttributeComponentDefinition */
            return $container->get($key);
        }
        $type = $container->find(AttributeComponentDefinition::TYPE, $name);
        if (is_string($type) && class_exists($type)) {
            return Definitions::attributeDefinition($type);
        }
        return null;
    }

    public function bindables(ComponentDefinition $def): BindablesInfo
    {
        return $this->bindablesCache[$def] ??= $def instanceof ElementComponentDefinition
            ? BindablesInfo::forElement($def)
            : ($def instanceof AttributeComponentDefinition
                ? BindablesInfo::forAttribute($def)
                : new BindablesInfo([], [], null));
    }

    public function registerLocalDependency(Container $container, mixed $dependency): void
    {
        self::registerInto($container, [$dependency]);
    }

    /**
     * Register a definition's dependencies into the given (usually
     * per-component child) container.
     */
    public function registerDependencies(Container $container, ComponentDefinition $def): Container
    {
        if ($def->dependencies === []) {
            return $container;
        }
        $child = $container->createChild();
        self::registerInto($child, $def->dependencies);
        return $child;
    }

    /**
     * @param list<mixed> $dependencies
     */
    public static function registerInto(Container $container, array $dependencies): void
    {
        foreach ($dependencies as $dep) {
            if ($dep instanceof ComponentDefinition) {
                Resources::registerDefinition($container, $dep);
                if ($dep->dependencies !== []) {
                    self::registerInto($container, $dep->dependencies);
                }
            } elseif (is_string($dep) && class_exists($dep)) {
                Resources::registerClass($container, $dep);
                $kind = Definitions::resourceKind($dep);
                if ($kind !== null) {
                    $depDef = $kind['type'] === ElementComponentDefinition::TYPE
                        ? Definitions::elementDefinition($dep)
                        : ($kind['type'] === AttributeComponentDefinition::TYPE
                            ? Definitions::attributeDefinition($dep)
                            : null);
                    if ($depDef !== null && $depDef->dependencies !== []) {
                        self::registerInto($container, $depDef->dependencies);
                    }
                }
            } elseif (is_object($dep) && method_exists($dep, 'register')) {
                $dep->register($container);
            } else {
                $container->register($dep);
            }
        }
    }
}
