<?php

declare(strict_types=1);

namespace Aurelia\Router;

/**
 * Result of `Router::resolve` — the resolved tree plus the root
 * context registered in the request container.
 */
final class RouteResolution
{
    public function __construct(
        public readonly RouteTree $tree,
        public readonly RouteContext $rootContext,
        public readonly string $basePath,
        /** The raw request path (minus base) that produced this resolution. */
        public readonly string $requestedPath = '',
    ) {
    }

    /**
     * The response status the resolution implies: 404 when an
     * instruction matched no route (whether or not a fallback
     * rendered), else 200.
     */
    public function status(): int
    {
        return $this->tree->hasUnmatched ? 404 : 200;
    }

    /**
     * The document title derived from the resolved tree (or from the
     * `buildTitle` option).
     */
    public function title(): ?string
    {
        $options = $this->tree->options;
        if ($options->buildTitle instanceof \Closure) {
            return ($options->buildTitle)($this->tree);
        }
        return $this->tree->getTitle($options->titleSeparator);
    }
}
