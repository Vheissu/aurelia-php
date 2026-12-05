<?php

declare(strict_types=1);

namespace Aurelia\Router;

/**
 * Class-level route configuration, mirroring the `@route` decorator of the
 * TypeScript router:
 *
 *   #[Route(path: 'users/:id', id: 'user', title: 'User', routes: [...])]
 *   final class UserPage {}
 *
 * Equivalent static configuration on the class is also supported (static
 * $routes / $id / $title / $redirectTo / $caseSensitive / $viewport /
 * $data / $nav / $fallback properties or a `static $au` route entry), via
 * RouteMetadata::getRouteConfig().
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Route
{
    /**
     * @param string|list<string> $path Route path pattern(s), e.g.
     *        'users/:id' or ['users', 'users/:id'].
     * @param array<array-key, mixed> $data Arbitrary data merged onto the
     *        route node's `data`.
     * @param list<mixed> $routes Child route entries: class-strings,
     *        config arrays, Route or RouteConfig instances.
     */
    public function __construct(
        public string|array $path = '',
        public ?string $id = null,
        public string|\Closure|null $title = null,
        public ?string $redirectTo = null,
        public bool $caseSensitive = false,
        public ?string $viewport = null,
        public array $data = [],
        public array $routes = [],
        public mixed $fallback = null,
        public ?bool $nav = null,
    ) {
    }
}
