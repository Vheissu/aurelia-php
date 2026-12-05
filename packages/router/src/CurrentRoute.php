<?php

declare(strict_types=1);

namespace Aurelia\Router;

/**
 * Request-scoped snapshot of the resolved navigation — injectable into
 * components. Populated by `Aurelia::handle()` after route resolution.
 */
final class CurrentRoute
{
    /** The canonical path of the resolved route tree (no base path). */
    public readonly string $path;

    /** The resolved URL including base path. */
    public readonly string $url;

    /** The computed title. */
    public readonly string $title;

    /** @var array<int|string, string|list<string>> */
    public readonly array $query;

    /** @var list<ParameterInformation> */
    public readonly array $parameterInformation;

    public function __construct(RouteResolution $resolution)
    {
        $tree = $resolution->tree;
        // the canonical resolved path; falls back to the raw request
        // path when nothing matched (e.g. a 404 fallback page)
        $path = $tree->toPath();
        if ($path === '') {
            $path = $resolution->requestedPath;
        }
        $this->path = $path;
        $url = rtrim($resolution->basePath, '/') . '/' . $path;
        if ($tree->queryParams !== []) {
            $qs = http_build_query($tree->queryParams);
            if ($qs !== '') {
                $url .= '?' . $qs;
            }
        }
        if ($tree->fragment !== null && $tree->fragment !== '') {
            $url .= '#' . $tree->fragment;
        }
        $this->url = $url === '//' ? '/' : $url;
        $this->title = $resolution->title() ?? '';
        $this->query = $tree->queryParams;
        $this->parameterInformation = $tree->root === null
            ? []
            : array_map(
                fn (RouteNode $n) => ParameterInformation::create($n),
                $tree->root->children,
            );
    }
}
