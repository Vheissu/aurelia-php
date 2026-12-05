<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\Kernel\Container;
use Aurelia\RouteRecognizer\ConfigurableRoute;
use Aurelia\RouteRecognizer\Endpoint;
use Aurelia\RouteRecognizer\RecognizedRoute;
use Aurelia\RouteRecognizer\RouteRecognizer;
use Aurelia\RuntimeHtml\ResourceResolver;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * The routing configuration context of one component level — port of
 * the TS `RouteConfigContext`. Holds the component's own RouteConfig,
 * the normalized `childRoutes` and the RouteRecognizer populated with
 * their paths (registered under every ancestor path so multi-level
 * paths recognize in one shot).
 */
final class RouteConfigContext
{
    public readonly RouteConfigContext $root;

    /** @var list<RouteConfig> */
    public array $childRoutes = [];

    /** @internal
     * @var RouteRecognizer<RouteConfig>
     */
    public readonly RouteRecognizer $recognizer;

    public readonly ?NavigationModel $navigationModel;

    public readonly string $friendlyPath;

    /** @var list<string>|null */
    private ?array $parentPaths = null;

    public function __construct(
        public readonly ?RouteConfigContext $parent,
        public readonly ?ElementComponentDefinition $component,
        public readonly RouteConfig $config,
        private readonly Container $rootContainer,
        public readonly RouterOptions $options,
    ) {
        $this->root = $parent->root ?? $this;
        $this->friendlyPath = ($parent === null ? '' : $parent->friendlyPath . '/')
            . ($component->name ?? 'root');
        $this->recognizer = ($options->useEagerLoading && $parent !== null)
            ? $parent->recognizer
            : new RouteRecognizer();
        $this->navigationModel = $options->useNavigationModel ? new NavigationModel($this->parentPaths()) : null;
        $this->processConfig($config);
    }

    public function isRoot(): bool
    {
        return $this->parent === null;
    }

    private function processConfig(RouteConfig $config): void
    {
        foreach ($config->routes as $entry) {
            $rdConfig = $this->resolveRouteConfiguration($entry, $config);
            if ($rdConfig === null) {
                continue;
            }
            foreach ($rdConfig->paths() as $path) {
                $this->addRoutePath($path, $rdConfig->caseSensitive, $rdConfig);
            }
            $this->navigationModel?->addRoute($rdConfig);
            $this->childRoutes[] = $rdConfig;
        }
    }

    /**
     * Resolve a `routes` entry to a RouteConfig — port of
     * `resolveRouteConfiguration` for the eager (non-lazy) shapes:
     * class-strings / instances / definitions / element names are cloned
     * child configs; arrays carry an optional `component` override.
     */
    public function resolveRouteConfiguration(mixed $entry, ?RouteConfig $parentConfig = null): ?RouteConfig
    {
        if ($entry instanceof RouteConfig) {
            return $entry;
        }
        if ($entry instanceof Route) {
            return RouteConfig::create($entry, null);
        }

        if (is_array($entry)) {
            $hasComponent = array_key_exists('component', $entry);
            $isRedirectOnly = isset($entry['redirectTo']) && !$hasComponent;
            if ($isRedirectOnly) {
                return RouteConfig::create($entry, null);
            }
            if ($hasComponent) {
                $component = $entry['component'];
                $own = is_object($component) || (is_string($component) && class_exists($component))
                    ? RouteMetadata::getRouteConfig($component)
                    : null;
                if ($own === null) {
                    // component without own config: create from entry
                    return RouteConfig::create($entry, null);
                }
                return $own->applyChildRouteConfig($entry, $parentConfig);
            }
            return RouteConfig::create($entry, null);
        }

        // string / instance / definition: a component reference
        $own = RouteMetadata::getRouteConfig($entry);
        if ($own !== null) {
            return $own->clone();
        }
        // element-name string or unconfigured class: build a bare config
        if (is_string($entry) && class_exists($entry)) {
            return RouteConfig::create('', $entry);
        }
        $def = $this->resolveElementName($entry);
        if ($def !== null) {
            $own = RouteMetadata::getRouteConfig($def);
            return $own?->clone() ?? RouteConfig::create('', $def);
        }
        return null;
    }

    /**
     * Resolve an element name (e.g. 'user-page') to its definition via
     * the root container's resource resolver.
     */
    public function resolveElementName(mixed $name): ?ElementComponentDefinition
    {
        if (!is_string($name) || class_exists($name)) {
            return null;
        }
        try {
            $resolver = $this->rootContainer->get(ResourceResolver::class);
            return $resolver->el($this->rootContainer, $name);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Port of `recognize`: consult this context's recognizer, optionally
     * walking ancestors until a match is found.
     *
     * @param list<RecognizedRoute<RouteConfig>>|null $relativeTo
     * @return list<MatchedRoute>|null
     */
    public function recognize(string $path, bool $searchAncestor = false, ?array $relativeTo = null): ?array
    {
        $current = $this;
        while (true) {
            /** @var list<RecognizedRoute<RouteConfig>>|null $results */
            $results = $current->recognizer->recognize($path, $relativeTo);
            if ($results !== null) {
                break;
            }
            $parent = $current->parent;
            if (!$searchAncestor || $parent === null) {
                return null;
            }
            $current = $parent;
        }

        return array_map(
            fn (RecognizedRoute $r) => new MatchedRoute(
                $r,
                isset($r->params[RouteRecognizer::RESIDUE]) ? $r->params[RouteRecognizer::RESIDUE] : null,
            ),
            $results,
        );
    }

    /**
     * Cartesian product of ancestor route paths — registered as
     * parentPath prefixes when adding child routes to the recognizer.
     *
     * @return list<string>
     */
    private function parentPaths(): array
    {
        if (!$this->options->useEagerLoading) {
            return [];
        }
        if ($this->parentPaths !== null) {
            return $this->parentPaths;
        }
        $parentPaths = [''];
        $current = $this;
        while ($current->parent !== null) {
            $next = [];
            foreach ($current->config->paths() as $p) {
                foreach ($parentPaths as $pp) {
                    $next[] = $pp === '' ? $p : "{$p}/{$pp}";
                }
            }
            $parentPaths = $next;
            $current = $current->parent;
        }
        return $this->parentPaths = array_values(array_filter($parentPaths, fn ($p) => $p !== ''));
    }

    private function addRoutePath(string $path, bool $caseSensitive, RouteConfig $handler): void
    {
        $parentPaths = $this->parentPaths();
        if ($parentPaths === []) {
            $this->recognizer->add(new ConfigurableRoute($path, $caseSensitive, $handler), true);
            return;
        }
        foreach ($parentPaths as $parentPath) {
            $this->recognizer->add(new ConfigurableRoute($path, $caseSensitive, $handler), true, $parentPath);
        }
    }

    /**
     * Port of `_generateViewportInstruction`: resolve a component
     * reference (route-id string, RouteConfig, config array,
     * class-string, definition) into a concrete ViewportInstruction
     * with a recognized route and a generated path.
     *
     * @param ViewportInstruction|array{component: mixed, params?: array<string,string>, viewport?: ?string, open?: int, close?: int, children?: list<mixed>} $instruction
     * @return array{vi: ViewportInstruction, query: array<int|string,string>}|null
     */
    public function generateViewportInstruction(ViewportInstruction|array $instruction, ?string $parentRoutePath = null): ?array
    {
        if (is_array($instruction)) {
            $instruction = ViewportInstruction::create($instruction);
        }
        $component = $instruction->component;
        $params = $instruction->params ?? [];

        $paths = null;
        $throwError = false;
        if ($component instanceof RouteConfig) {
            $paths = $component->paths();
            $throwError = true;
        } elseif (is_string($component) && !class_exists($component)) {
            // route id lookup
            $rd = null;
            foreach ($this->childRoutes as $cr) {
                if ($cr->id === $component) {
                    $rd = $cr;
                    break;
                }
            }
            if ($rd === null) {
                return null;
            }
            $paths = $rd->paths();
        } elseif (is_string($component) || is_object($component)) {
            // component reference: collect the paths of child routes
            // bound to that component type
            $type = $component instanceof ElementComponentDefinition
                ? $component->type
                : (is_object($component) ? $component::class : $component);
            $paths = [];
            foreach ($this->childRoutes as $cr) {
                $crType = $cr->component instanceof ElementComponentDefinition
                    ? $cr->component->type
                    : (is_object($cr->component) && !($cr->component instanceof \Closure) ? $cr->component::class : (is_string($cr->component) ? $cr->component : null));
                if ($crType === $type) {
                    array_push($paths, ...$cr->paths());
                }
            }
            if ($paths === []) {
                return null;
            }
            $throwError = true;
        }

        if ($paths === null || $paths === []) {
            return null;
        }

        $best = null;
        $bestScore = 0;
        $errors = [];
        foreach ($paths as $path) {
            $res = $this->generatePath($path, $parentRoutePath, $params, $errors);
            if ($res === null) {
                continue;
            }
            if ($best === null || count($res['consumed']) > $bestScore) {
                $best = $res;
                $bestScore = count($res['consumed']);
            }
        }

        if ($best === null) {
            if ($throwError) {
                throw new RouterException('Could not generate routing instruction: ' . implode(' ', $errors));
            }
            return null;
        }

        // generate children against the child's own config context when
        // requested by the caller (children passed as instructions)
        $children = $instruction->children;
        $query = $best['query'];
        $vi = new ViewportInstruction(
            $instruction->open,
            $instruction->close,
            new MatchedRoute(new RecognizedRoute($best['endpoint'], $best['path'], $best['consumed']), null),
            $best['path'],
            $instruction->viewport,
            null,
            $children,
        );
        return ['vi' => $vi, 'query' => $query];
    }

    /**
     * Generate a concrete path for a configured route path by
     * substituting parameters — port of the `core` closure in
     * `_generateViewportInstruction`.
     *
     * @param array<int|string, string> $params
     * @param list<string> $errors
     * @return array{path: string, endpoint: Endpoint<RouteConfig>, consumed: array<string,string>, query: array<int|string,string>}|null
     */
    private function generatePath(string $path, ?string $parentRoutePath, array $params, array &$errors): ?array
    {
        $endpoint = $this->recognizer->getEndpoint(
            ($parentRoutePath !== null && $parentRoutePath !== '') ? "{$parentRoutePath}/{$path}" : $path,
        );
        if ($endpoint === null) {
            $errors[] = "No endpoint found for the path: '{$path}'.";
            return null;
        }
        $consumed = [];
        foreach ($endpoint->params as $param) {
            $key = $param->name;
            $value = $params[$key] ?? null;
            if ($value === null || (string) $value === '') {
                if (!$param->isOptional) {
                    $errors[] = "No value for the required parameter '{$key}' is provided for the path: '{$path}'.";
                    return null;
                }
                $value = '';
            } else {
                if (!$param->satisfiesPattern((string) $value)) {
                    $errors[] = "The value '{$value}' for the parameter '{$key}' does not satisfy the pattern '{$param->pattern}'.";
                    return null;
                }
                $consumed[$key] = (string) $value;
            }

            $pattern = $param->isStar
                ? "*{$key}"
                : ($param->isOptional ? ":{$key}?" : ":{$key}");
            $path = str_replace($pattern, rawurlencode((string) $value), $path);
        }
        $query = array_diff_key($params, $consumed);
        $path = (string) preg_replace('~//~', '/', $path);
        return ['path' => $path, 'endpoint' => $endpoint, 'consumed' => $consumed, 'query' => $query];
    }
}
