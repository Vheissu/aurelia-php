<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\RuntimeHtml\Definitions;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * Reads a component's own route configuration from the `#[Route]`
 * attribute, static properties, `static $au` route entries and the
 * `getRouteConfig()` instance hook — the PHP equivalent of the TS
 * router's `Route.getConfig()` / `resolveRouteConfiguration()`.
 */
final class RouteMetadata
{
    /** @var array<string, RouteConfig|null> */
    private static array $configCache = [];

    /** @var array<string, array<string, mixed>> */
    private static array $staticsCache = [];

    /**
     * The component's own normalized RouteConfig, or null when the
     * component carries no route configuration at all.
     *
     * @param class-string|object|ElementComponentDefinition $component
     */
    public static function getRouteConfig(mixed $component): ?RouteConfig
    {
        $type = self::typeOf($component);
        if ($type === null) {
            return null;
        }
        return self::$configCache[$type] ??= self::buildConfig($component, $type);
    }

    /**
     * The `Type?.x` static config map used by `RouteConfig::create` as
     * defaults — static props on the class plus a `static $au` 'route'
     * entry; `#[Route]` is consulted by `buildConfig` instead.
     *
     * @param class-string|ElementComponentDefinition|null $type
     * @return array<string, mixed>
     */
    public static function typeConfig(string|ElementComponentDefinition|null $type): array
    {
        if ($type === null) {
            return [];
        }
        if ($type instanceof ElementComponentDefinition) {
            $type = $type->type;
            if ($type === null) {
                return [];
            }
        }
        if (isset(self::$staticsCache[$type]) || !class_exists($type)) {
            return self::$staticsCache[$type] ?? [];
        }

        $rc = new \ReflectionClass($type);
        $out = [];
        foreach (['id', 'title', 'redirectTo', 'caseSensitive', 'viewport', 'data', 'routes', 'nav', 'fallback', 'path'] as $prop) {
            if ($rc->hasProperty($prop)) {
                $p = $rc->getProperty($prop);
                if ($p->isStatic()) {
                    $p->setAccessible(true);
                    $out[$prop] = $p->getValue();
                }
            }
        }
        $au = self::staticAu($rc);
        if (is_array($au) && isset($au['route']) && is_array($au['route'])) {
            $out = array_merge($au['route'], $out);
        }
        return self::$staticsCache[$type] = $out;
    }

    /**
     * Build the component's own RouteConfig: `#[Route]` when present,
     * else static config when any route-related static exists, else null.
     *
     * @param class-string|object|ElementComponentDefinition $component
     * @param class-string $type
     */
    private static function buildConfig(mixed $component, string $type): ?RouteConfig
    {
        $rc = new \ReflectionClass($type);
        $attrs = $rc->getAttributes(Route::class);
        if ($attrs !== []) {
            /** @var Route $route */
            $route = $attrs[0]->newInstance();
            $config = [
                'path' => $route->path,
                'id' => $route->id,
                'title' => $route->title,
                'redirectTo' => $route->redirectTo,
                'caseSensitive' => $route->caseSensitive,
                'viewport' => $route->viewport,
                'data' => $route->data,
                'routes' => $route->routes,
                'fallback' => $route->fallback,
                'nav' => $route->nav,
            ];
            // attribute entries do not overwrite explicit static props
            foreach (self::typeConfig($type) as $key => $value) {
                if (!isset($config[$key]) || $config[$key] === [] || $config[$key] === false) {
                    $config[$key] = $value;
                }
            }
            return RouteConfig::create($config, $component instanceof ElementComponentDefinition ? $component : $type);
        }

        $statics = self::typeConfig($type);
        if ($statics === []) {
            return null;
        }
        return RouteConfig::create(
            [
                'path' => $statics['path'] ?? '',
                'id' => $statics['id'] ?? null,
                'title' => $statics['title'] ?? null,
                'redirectTo' => $statics['redirectTo'] ?? null,
                'caseSensitive' => $statics['caseSensitive'] ?? false,
                'viewport' => $statics['viewport'] ?? null,
                'data' => $statics['data'] ?? [],
                'routes' => $statics['routes'] ?? [],
                'fallback' => $statics['fallback'] ?? null,
                'nav' => $statics['nav'] ?? null,
            ],
            $component instanceof ElementComponentDefinition ? $component : $type,
        );
    }

    /**
     * The `static $au` definition array of a class, or null.
     *
     * @return array<string, mixed>|null
     * @param \ReflectionClass<object> $rc
     */
    private static function staticAu(\ReflectionClass $rc): ?array
    {
        if (!$rc->hasProperty('au')) {
            return null;
        }
        $p = $rc->getProperty('au');
        if (!$p->isStatic()) {
            return null;
        }
        $p->setAccessible(true);
        $v = $p->getValue();
        return is_array($v) ? $v : null;
    }

    /**
     * Resolve a component reference to its element definition:
     * class-string, instance, existing definition, or element name
     * (returns null for names — those resolve through the resource
     * resolver where a container is available).
     *
     * @param class-string|object|ElementComponentDefinition $component
     */
    public static function definitionFor(mixed $component): ?ElementComponentDefinition
    {
        if ($component instanceof ElementComponentDefinition) {
            return $component;
        }
        $type = is_object($component) ? $component::class : $component;
        if (!class_exists($type)) {
            return null;
        }
        return Definitions::elementDefinition($type);
    }

    /**
     * @return class-string|null
     */
    private static function typeOf(mixed $component): ?string
    {
        if ($component instanceof ElementComponentDefinition) {
            return $component->type;
        }
        if (is_object($component)) {
            return $component::class;
        }
        return class_exists($component) ? $component : null;
    }
}
