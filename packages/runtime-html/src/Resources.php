<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\Resolver;
use Aurelia\TemplateCompiler\AttributeComponentDefinition;
use Aurelia\TemplateCompiler\ComponentDefinition;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * Registers components and resources into a container under
 * `au:resource:<kind>:<name>` keys (mirroring aurelia-core's resource
 * system). Accepted entries:
 *  - class-strings (attributes / static $au / conventions decide kind+name)
 *  - ElementComponentDefinition / AttributeComponentDefinition objects
 *  - objects with a `register(Container)` method (registries)
 *  - anything else -> plain container->register
 */
final class Resources
{
    public const string ELEMENT_PREFIX = 'au:resource:custom-element:';
    public const string ATTRIBUTE_PREFIX = 'au:resource:custom-attribute:';
    public const string ELEMENT_DEF_PREFIX = 'au:resource:custom-element-def:';
    public const string ATTRIBUTE_DEF_PREFIX = 'au:resource:custom-attribute-def:';
    public const string CONVERTER_PREFIX = 'au:resource:value-converter:';
    public const string BEHAVIOR_PREFIX = 'au:resource:binding-behavior:';
    public const string COMMAND_PREFIX = 'au:resource:binding-command:';
    public const string HOOKS_KEY = 'au:resource:lifecycle-hooks';

    public static function register(Container $container, mixed ...$entries): void
    {
        foreach ($entries as $entry) {
            if (is_string($entry) && class_exists($entry)) {
                self::registerClass($container, $entry);
            } elseif ($entry instanceof ComponentDefinition) {
                self::registerDefinition($container, $entry);
            } elseif (is_object($entry) && method_exists($entry, 'register')) {
                $entry->register($container);
            } else {
                $container->register($entry);
            }
        }
    }

    /**
     * @param class-string $class
     */
    public static function registerClass(Container $container, string $class): void
    {
        $kind = Definitions::resourceKind($class);
        if ($kind === null) {
            $container->register($class);
            return;
        }

        // register the class itself so container->get($class) resolves it.
        // Converters and binding behaviors may inject request-scoped
        // services (I18N, Request) — they are transient so each
        // resolution binds the requesting container's instances; a
        // root singleton would cache the first request's services.
        if (!$container->has($class)) {
            if ($kind['type'] === 'value-converter' || $kind['type'] === 'binding-behavior') {
                Registration::transient($class, $class)->register($container);
            } else {
                $container->register($class);
            }
        }

        $key = 'au:resource:' . $kind['type'] . ':' . $kind['name'];
        Registration::aliasTo($class, $key)->register($container);
        foreach ($kind['aliases'] as $alias) {
            Registration::aliasTo($class, 'au:resource:' . $kind['type'] . ':' . $alias)->register($container);
        }

        // component defs are reachable without instantiating the class
        if ($kind['type'] === ElementComponentDefinition::TYPE) {
            $def = Definitions::elementDefinition($class);
            self::registerDefinitionKeys($container, $def, self::ELEMENT_DEF_PREFIX);
        } elseif ($kind['type'] === AttributeComponentDefinition::TYPE) {
            $def = Definitions::attributeDefinition($class);
            self::registerDefinitionKeys($container, $def, self::ATTRIBUTE_DEF_PREFIX);
        } elseif ($kind['type'] === 'lifecycle-hooks') {
            $container->get(LifecycleHooksRegistry::class)->add($class);
        } elseif ($kind['type'] === 'binding-command' || $kind['type'] === 'attribute-pattern') {
            $container->get(RuntimeConfiguration::class)->registerExtension($kind['type'], $kind['name'], $class);
        }
    }

    public static function registerDefinition(Container $container, ComponentDefinition $def): void
    {
        $prefix = $def instanceof ElementComponentDefinition
            ? self::ELEMENT_DEF_PREFIX
            : self::ATTRIBUTE_DEF_PREFIX;
        self::registerDefinitionKeys($container, $def, $prefix);
        // a def may carry a PHP class as its type; register it so the
        // class-based lookup + instantiation path works too
        if ($def->type !== null && class_exists($def->type) && !$container->has($def->type)) {
            $container->register($def->type);
        }
    }

    /**
     * Register a definition under `-def` resource keys so the
     * ResourceResolver can fetch it without a class.
     */
    private static function registerDefinitionKeys(Container $container, ComponentDefinition $def, string $prefix): void
    {
        $key = $prefix . $def->name;
        if (!$container->has($key)) {
            Registration::instance($key, $def)->register($container);
        }
        foreach ($def->aliases as $alias) {
            $aliasKey = $prefix . $alias;
            if (!$container->has($aliasKey)) {
                Registration::instance($aliasKey, $def)->register($container);
            }
        }
    }
}
