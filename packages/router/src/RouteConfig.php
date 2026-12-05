<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * Normalized route configuration — port of the TypeScript router's
 * `RouteConfig` (packages/router/src/route.ts).
 *
 * A route entry may be given as:
 *  - a string or list of strings (the path pattern(s))
 *  - a config array (`['path' => ..., 'component' => ..., 'id' => ...]`)
 *  - a `Route` attribute instance
 *  - a `RouteConfig` instance (used as-is)
 */
final class RouteConfig
{
    public const DEFAULT_VIEWPORT = 'default';

    /**
     * True when `id` was derived from the path rather than configured
     * explicitly — mirrors TS `conventionIdConfigs`; such ids are
     * finalized to the path on clone/child-config application.
     */
    public bool $idIsConvention = false;

    /** @var class-string|object|ElementComponentDefinition|null */
    public mixed $component = null;

    /**
     * @param list<string> $path
     * @param array<array-key, mixed> $data
     * @param list<mixed> $routes
     */
    public function __construct(
        public string $id,
        public array $path,
        public string|\Closure|null $title,
        public ?string $redirectTo,
        public bool $caseSensitive,
        public string $viewport,
        public array $data,
        public array $routes,
        public mixed $fallback,
        mixed $component,
        public bool $nav,
    ) {
        $this->component = $component;
    }

    /**
     * The route's path patterns. When no path was configured it falls back
     * to the component's element name + aliases (TS `path` getter).
     *
     * @return list<string>
     */
    public function paths(): array
    {
        if ($this->path !== []) {
            return $this->path;
        }
        $component = $this->component;
        $name = null;
        if ($component instanceof ElementComponentDefinition) {
            $name = $component->name;
        } elseif (is_string($component) || is_object($component)) {
            $def = RouteMetadata::definitionFor($component);
            $name = $def?->name;
        }
        return $this->path = [$name ?? ''];
    }

    /**
     * Port of `RouteConfig._create`.
     *
     * @param mixed $configOrPath string|string[]|array|Route|RouteConfig
     * @param class-string|ElementComponentDefinition|null $type The
     *        component whose own static configuration supplies defaults.
     */
    public static function create(mixed $configOrPath, string|ElementComponentDefinition|null $type = null): self
    {
        if ($configOrPath instanceof self) {
            return $configOrPath;
        }

        $s = RouteMetadata::typeConfig($type); // Type?.x equivalents

        if (is_string($configOrPath) || self::isStringList($configOrPath)) {
            $path = self::ensureStringList($configOrPath);
            $id = $s['id'] ?? self::ensureString($path);
            $config = new self(
                $id,
                $path,
                $s['title'] ?? null,
                $s['redirectTo'] ?? null,
                $s['caseSensitive'] ?? false,
                $s['viewport'] ?? self::DEFAULT_VIEWPORT,
                $s['data'] ?? [],
                $s['routes'] ?? [],
                $s['fallback'] ?? null,
                $type,
                $s['nav'] ?? true,
            );
            if (!isset($s['id'])) {
                $config->idIsConvention = true;
            }
            return $config->finalizeId();
        }

        if ($configOrPath instanceof Route) {
            $configOrPath = [
                'path' => $configOrPath->path,
                'id' => $configOrPath->id,
                'title' => $configOrPath->title,
                'redirectTo' => $configOrPath->redirectTo,
                'caseSensitive' => $configOrPath->caseSensitive,
                'viewport' => $configOrPath->viewport,
                'data' => $configOrPath->data,
                'routes' => $configOrPath->routes,
                'fallback' => $configOrPath->fallback,
                'nav' => $configOrPath->nav,
            ];
        }

        if (is_array($configOrPath)) {
            $c = $configOrPath;
            $path = self::ensureStringList($c['path'] ?? $s['path'] ?? []);
            $id = $c['id'] ?? $s['id'] ?? self::ensureString($path);
            $config = new self(
                is_string($id) ? $id : self::ensureString($path),
                $path,
                $c['title'] ?? $s['title'] ?? null,
                $c['redirectTo'] ?? $s['redirectTo'] ?? null,
                $c['caseSensitive'] ?? $s['caseSensitive'] ?? false,
                $c['viewport'] ?? $s['viewport'] ?? self::DEFAULT_VIEWPORT,
                array_merge($s['data'] ?? [], is_array($c['data'] ?? null) ? $c['data'] : []),
                [...self::ensureList($c['routes'] ?? []), ...self::ensureList($s['routes'] ?? [])],
                $c['fallback'] ?? $s['fallback'] ?? null,
                $c['component'] ?? $type,
                $c['nav'] ?? $s['nav'] ?? true,
            );
            if (!isset($c['id']) && !isset($s['id'])) {
                $config->idIsConvention = true;
            }
            return $config->finalizeId();
        }

        throw new RouterException(sprintf(
            'Route configuration must be a string, string list, config array, Route or RouteConfig; got %s',
            get_debug_type($configOrPath),
        ));
    }

    /**
     * Port of `_applyChildRouteConfig`: this config is the component's own
     * config; `$config` provides child-level overrides.
     *
     * @param array<string,mixed>|Route|RouteConfig|string $config
     */
    public function applyChildRouteConfig(array|Route|RouteConfig|string $config, ?RouteConfig $parentConfig = null): self
    {
        if ($config instanceof self) {
            $config = [
                'path' => $config->path,
                'id' => $config->idIsConvention ? null : $config->id,
                'title' => $config->title,
                'redirectTo' => $config->redirectTo,
                'caseSensitive' => $config->caseSensitive,
                'viewport' => $config->viewport,
                'data' => $config->data,
                'routes' => $config->routes,
                'fallback' => $config->fallback,
                'nav' => $config->nav,
            ];
        } elseif ($config instanceof Route) {
            $config = [
                'path' => $config->path,
                'id' => $config->id,
                'title' => $config->title,
                'redirectTo' => $config->redirectTo,
                'caseSensitive' => $config->caseSensitive,
                'viewport' => $config->viewport,
                'data' => $config->data,
                'routes' => $config->routes,
                'fallback' => $config->fallback,
                'nav' => $config->nav,
            ];
        } elseif (is_string($config)) {
            $config = ['path' => $config];
        }

        $path = self::ensureStringList($config['path'] ?? $this->path);
        $id = $config['id'] ?? ($this->idIsConvention ? self::ensureString($path) : $this->id);
        $child = new self(
            is_string($id) ? $id : self::ensureString($path),
            $path,
            $config['title'] ?? $this->title,
            $config['redirectTo'] ?? $this->redirectTo,
            $config['caseSensitive'] ?? $this->caseSensitive,
            $config['viewport'] ?? $this->viewport,
            $config['data'] ?? $this->data,
            $config['routes'] ?? $this->routes,
            $config['fallback'] ?? $this->fallback ?? $parentConfig?->fallback,
            $this->component, // child config never overwrites the component
            $config['nav'] ?? $this->nav,
        );
        $child->idIsConvention = !isset($config['id']) && $this->idIsConvention;
        return $child->finalizeId();
    }

    /** Port of `_clone`. */
    public function clone(): self
    {
        $clone = new self(
            $this->id,
            $this->path,
            $this->title,
            $this->redirectTo,
            $this->caseSensitive,
            $this->viewport,
            $this->data,
            $this->routes,
            $this->fallback,
            $this->component,
            $this->nav,
        );
        $clone->idIsConvention = $this->idIsConvention;
        return $clone->finalizeId();
    }

    /**
     * Port of `_getFallback`: a callable fallback that is not a component
     * class is invoked with (vi, node, ctx).
     */
    public function getFallback(ViewportInstruction $vi, RouteNode $node, RouteContext $ctx): mixed
    {
        $fallback = $this->fallback;
        if ($fallback instanceof \Closure) {
            return $fallback($vi, $node, $ctx);
        }
        return $fallback;
    }

    private function finalizeId(): self
    {
        if ($this->idIsConvention) {
            $this->id = self::ensureString($this->path);
        }
        return $this;
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function ensureStringList(mixed $value): array
    {
        if (is_string($value)) {
            // a configured '' path is meaningful (empty-path route) —
            // only absent/null config falls back to the element name
            return [$value];
        }
        if (is_array($value)) {
            return array_values(array_filter($value, 'is_string'));
        }
        return [];
    }

    private static function ensureString(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_array($value)) {
            return (string) ($value[0] ?? '');
        }
        return '';
    }

    /**
     * @return list<mixed>
     */
    private static function ensureList(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    private static function isStringList(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        if (array_is_list($value) === false) {
            return false;
        }
        foreach ($value as $v) {
            if (!is_string($v)) {
                return false;
            }
        }
        return $value !== [];
    }
}
