<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\RouteRecognizer\Endpoint;

/**
 * A route entry exposed on the navigation model (`RouteContext::
 * navigationModel->routes`) — mirrors the TS `INavigationRoute` shape.
 */
final class NavigationModelRoute
{
    public bool $isActive = false;

    /** @internal
     * @var Endpoint<RouteConfig>|null
     */
    private ?Endpoint $endpoint = null;

    /**
     * @param list<string> $path the configured route paths
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly ?string $id,
        public readonly array $path,
        public readonly mixed $title,
        public readonly array $data,
    ) {
    }

    /** @internal
     * @param Endpoint<RouteConfig>|null $endpoint
     */
    public function setEndpoint(?Endpoint $endpoint): void
    {
        $this->endpoint = $endpoint;
    }

    /** @internal
     * @return Endpoint<RouteConfig>|null
     */
    public function endpoint(): ?Endpoint
    {
        return $this->endpoint;
    }
}

/**
 * Ordered collection of the routes of one routing level — the server
 * port of the TS `NavigationModel`.
 */
final class NavigationModel
{
    /** @var list<NavigationModelRoute> */
    public array $routes = [];

    /**
     * @param list<string> $parentPaths absolute paths of ancestor levels
     */
    public function __construct(
        public readonly array $parentPaths,
    ) {
    }

    /**
     * Port of `_addRoute`: `nav` routes (non-redirect) become navigation
     * entries; `isActive` is refreshed by `setIsActive` after the route
     * tree is built.
     */
    public function addRoute(RouteConfig $route): void
    {
        if (!$route->nav || $route->redirectTo !== null) {
            return;
        }
        $this->routes[] = new NavigationModelRoute(
            $route->id,
            $route->paths(),
            $route->title,
            $route->data,
        );
    }

    /**
     * Port of `_setIsActive`: resolve each nav path to its recognizer
     * endpoint and mark the route active when that endpoint is present
     * in the resolved route tree.
     */
    public function setIsActive(RouteTree $tree, RouteConfigContext $context): void
    {
        $active = [];
        foreach ($tree->allNodes() as $node) {
            $ep = $node->instruction?->recognizedRoute?->route->endpoint;
            if ($ep !== null) {
                $active[spl_object_id($ep)] = true;
            }
        }
        foreach ($this->routes as $route) {
            $active2 = false;
            foreach ($route->path as $p) {
                $ep = $context->recognizer->getEndpoint($p);
                $route->setEndpoint($ep);
                if ($ep !== null && isset($active[spl_object_id($ep)])) {
                    $active2 = true;
                    break;
                }
            }
            $route->isActive = $active2;
        }
    }
}
