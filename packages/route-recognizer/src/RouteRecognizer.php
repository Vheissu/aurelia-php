<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/**
 * 1:1 port of aurelia-core's route-recognizer (index.ts): static,
 * `:param`, `:param?`, `*rest`, constraints `:id{{^\d+$}}`, case
 * sensitivity, ranking, residue.
 *
 * @template T
 */
final class RouteRecognizer
{
    public const string RESIDUE = '$$residue';

    private const string ROUTE_PARAMETER_PATTERN = '/^:(?<name>[^?\s{}]+)(?:\{\{(?<constraint>.+)\}\})?(?<optional>\?)?$/';

    /** @var State<T> */
    private readonly State $rootState;

    /** @var array<string, array{0: list<RecognizedRoute<T>>, 1: State<T>}|null> */
    private array $cache = [];

    /** @var array<string, Endpoint<T>> */
    private array $endpointLookup = [];

    public function __construct()
    {
        /** @var State<T> $rootState */
        $rootState = new State(null, null, '');
        $this->rootState = $rootState;
    }

    /**
     * @param ConfigurableRoute<T>|array{path: string, caseSensitive?: bool, handler: T}|list<ConfigurableRoute<T>|array{path: string, caseSensitive?: bool, handler: T}> $routeOrRoutes
     */
    public function add(ConfigurableRoute|array $routeOrRoutes, bool $addResidue = false, ?string $parentPath = null): void
    {
        if (self::isRouteList($routeOrRoutes)) {
            /** @var list<ConfigurableRoute<T>|array{path: string, caseSensitive?: bool, handler: T}> $routeOrRoutes */
            foreach ($routeOrRoutes as $route) {
                $endpoint = $this->doAdd($route, false, $parentPath);
                $params = $endpoint->params;
                $lastParam = end($params);
                // add residue iff the last parameter is not a star segment
                if (!$addResidue || ($lastParam !== false && $lastParam->isStar)) {
                    continue;
                }
                $r = $this->normalizeRoute($route);
                $endpoint->setResidualEndpoint($this->doAdd(
                    new ConfigurableRoute($r->path . '/*' . self::RESIDUE, $r->caseSensitive, $r->handler),
                    true,
                    $parentPath,
                ));
            }
        } else {
            /** @var ConfigurableRoute<T>|array{path: string, caseSensitive?: bool, handler: T} $routeOrRoutes */
            $endpoint = $this->doAdd($routeOrRoutes, false, $parentPath);
            $params = $endpoint->params;
            $r = $this->normalizeRoute($routeOrRoutes);
            $lastParam = end($params);
            if ($addResidue && !($lastParam !== false && $lastParam->isStar)) {
                $endpoint->setResidualEndpoint($this->doAdd(
                    new ConfigurableRoute($r->path . '/*' . self::RESIDUE, $r->caseSensitive, $r->handler),
                    true,
                    $parentPath,
                ));
            }
        }

        // clear the cache on state changes
        $this->cache = [];
    }

    /**
     * @return ConfigurableRoute<T>
     */
    private function normalizeRoute(mixed $route): ConfigurableRoute
    {
        if ($route instanceof ConfigurableRoute) {
            return $route;
        }
        /** @var array{path: string, caseSensitive?: bool, handler: T} $route */
        return new ConfigurableRoute($route['path'], ($route['caseSensitive'] ?? false) === true, $route['handler']);
    }

    /**
     * @param ConfigurableRoute<T>|array{path: string, caseSensitive?: bool, handler: T} $route
     * @return Endpoint<T>
     */
    private function doAdd(ConfigurableRoute|array $route, bool $addResidue, ?string $parentPath): Endpoint
    {
        $normalized = $this->normalizeRoute($route);
        $path = $parentPath === null ? $normalized->path : $parentPath . '/' . $normalized->path;
        if (isset($this->endpointLookup[$path])) {
            throw new \RuntimeException("Cannot add duplicate path '$path'.");
        }
        $configurableRoute = new ConfigurableRoute($normalized->path, $normalized->caseSensitive === true, $normalized->handler);

        // normalize leading, trailing and double slashes by ignoring
        // empty segments
        $parts = $path === '' ? [''] : array_values(array_filter(explode('/', $path), fn ($p) => $p !== ''));
        $params = [];

        $state = $this->rootState;
        $numParentParts = $parentPath === null ? 0 : count(array_filter(explode('/', $parentPath), fn ($p) => $p !== ''));
        $numParts = count($parts);

        for ($i = 0; $i < $numParts; ++$i) {
            $part = $parts[$i];
            // each segment begins with a slash — a non-segment state
            $state = $state->append(null, '/');

            if (str_starts_with($part, ':')) {
                preg_match(self::ROUTE_PARAMETER_PATTERN, $part, $m);
                $name = $m['name'] ?? '';
                $optional = $m['optional'] ?? null;
                $isOptional = $optional === '?';
                if ($name === self::RESIDUE) {
                    throw new \RuntimeException("Invalid parameter name; usage of the reserved parameter name '" . self::RESIDUE . "' is used.");
                }
                $constraint = $m['constraint'] ?? null;
                $pattern = $constraint !== null && $constraint !== '' ? $constraint : null;
                if ($i >= $numParentParts) {
                    $params[] = new Parameter($name, $isOptional, false, $pattern);
                }
                $state = (new DynamicSegment($name, $isOptional, $pattern))->appendTo($state);
            } elseif (str_starts_with($part, '*')) {
                $name = substr($part, 1);
                if ($name === self::RESIDUE) {
                    if (!$addResidue) {
                        throw new \RuntimeException("Invalid parameter name; usage of the reserved parameter name '" . self::RESIDUE . "' is used.");
                    }
                    $kind = SegmentKind::Residue;
                } else {
                    $kind = SegmentKind::Star;
                }
                if ($i >= $numParentParts) {
                    $params[] = new Parameter($name, true, true, null);
                }
                $state = (new StarSegment($name, $kind))->appendTo($state);
            } else {
                $state = (new StaticSegment($part, $configurableRoute->caseSensitive))->appendTo($state);
            }
        }

        $endpoint = new Endpoint($configurableRoute, $params);
        $state->setEndpoint($endpoint);
        $this->endpointLookup[$path] = $endpoint;
        return $endpoint;
    }

    /**
     * @param list<RecognizedRoute<T>>|null $relativeTo
     * @return list<RecognizedRoute<T>>|null
     */
    public function recognize(string $path, ?array $relativeTo = null): ?array
    {
        if ($relativeTo === null) {
            if (array_key_exists($path, $this->cache)) {
                return $this->cache[$path][0] ?? null;
            }
            $result = $this->doRecognize($path, $this->rootState);
            $this->cacheSet($path, $result);
            return $result !== null ? $result[0] : null;
        }

        $parentPath = implode('/', array_map(fn (RecognizedRoute $r) => $r->getFirstNonEmptyPath(), $relativeTo));
        $combinedPath = self::combinePaths($parentPath, $path);

        if (array_key_exists($combinedPath, $this->cache)) {
            $result = $this->cache[$combinedPath];
            return $result === null ? null : array_slice($result[0], count($relativeTo));
        }

        $parentResult = $this->cache[$parentPath] ?? null;
        if ($parentResult === null && array_key_exists($parentPath, $this->cache)) {
            return null;
        }
        if ($parentResult === null) {
            $parentResult = $this->doRecognize($parentPath, $this->rootState);
            if ($parentResult === null) {
                return null;
            }
        }

        $relativeResult = $this->doRecognize($path, $parentResult[1]);
        if ($relativeResult === null) {
            return null;
        }

        $routes = $relativeResult[0];
        if (count($routes) > 1 && $routes[0]->path === '') {
            $routes = array_slice($routes, 1);
        }
        $this->cacheSet($combinedPath, [array_merge($relativeTo, $routes), $relativeResult[1]]);

        return $routes;
    }

    /**
     * Bound the recognize cache — long-running workers must not grow it unboundedly.
     *
     * @param array{list<RecognizedRoute<T>>, State<T>}|null $value
     */
    private function cacheSet(string $key, ?array $value): void
    {
        if (count($this->cache) >= 512) {
            $this->cache = [];
        }
        $this->cache[$key] = $value;
    }

    private static function combinePaths(string $parentPath, string $childPath): string
    {
        if ($parentPath === '') {
            return $childPath;
        }
        if ($childPath === '') {
            return $parentPath;
        }
        if (str_ends_with($parentPath, '/')) {
            return str_starts_with($childPath, '/')
                ? $parentPath . substr($childPath, 1)
                : $parentPath . $childPath;
        }
        return str_starts_with($childPath, '/')
            ? $parentPath . $childPath
            : $parentPath . '/' . $childPath;
    }

    /**
     * @param State<T> $relativeToState
     * @return array{0: list<RecognizedRoute<T>>, 1: State<T>}|null
     */
    private function doRecognize(string $path, State $relativeToState): ?array
    {
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        if (strlen($path) > 1 && str_ends_with($path, '/')) {
            $path = substr($path, 0, -1);
        }

        $result = new RecognizeResult($relativeToState);
        $len = strlen($path);
        for ($i = 0; $i < $len; ++$i) {
            $result->advance($path[$i]);
            if ($result->isEmpty()) {
                return null;
            }
        }

        $candidate = $result->getSolution();
        if ($candidate === null) {
            return null;
        }

        return $candidate->getRoutes();
    }

    /**
     * @return Endpoint<T>|null
     */
    public function getEndpoint(string $path): ?Endpoint
    {
        return $this->endpointLookup[$path] ?? null;
    }

    private static function isRouteList(mixed $routes): bool
    {
        // a route list is a sequential array; a single route is a
        // ConfigurableRoute or an assoc array with a 'path' key
        return is_array($routes) && array_is_list($routes);
    }
}
