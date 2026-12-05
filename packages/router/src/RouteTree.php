<?php

declare(strict_types=1);

namespace Aurelia\Router;

/**
 * The resolved route tree for one request — a synchronous port of the
 * TS `RouteTree`/`ViewportInstructionTree` pairing.
 */
final class RouteTree
{
    public ?RouteNode $root = null;

    /** Set when any instruction failed to match a configured route. */
    public bool $hasUnmatched = false;

    /** Set when a route- or viewport-level fallback component renders. */
    public bool $usedFallback = false;

    /**
     * @param array<int|string, string|list<string>> $queryParams
     */
    public function __construct(
        public readonly RouterOptions $options,
        public readonly bool $isAbsolute,
        public array $queryParams,
        public readonly ?string $fragment,
    ) {
    }

    /**
     * @param array<int|string, string|list<string>> $query
     */
    public function mergeQuery(array $query): void
    {
        foreach ($query as $k => $v) {
            $this->queryParams[$k] = $v;
        }
    }

    /**
     * The canonical path of the resolved tree (top-level instructions
     * joined by `+`).
     */
    public function toPath(): string
    {
        if ($this->root === null) {
            return '';
        }
        return implode('+', array_map(
            fn (RouteNode $n) => $n->instruction?->toUrlComponent() ?? $n->finalPath,
            $this->root->children,
        ));
    }

    public function getTitle(string $separator): ?string
    {
        return $this->root?->getTitle($separator);
    }

    /**
     * All nodes in the tree, depth-first.
     *
     * @return list<RouteNode>
     */
    public function allNodes(): array
    {
        $nodes = [];
        $walk = function (RouteNode $n) use (&$walk, &$nodes): void {
            $nodes[] = $n;
            foreach ($n->children as $c) {
                $walk($c);
            }
        };
        if ($this->root !== null) {
            $walk($this->root);
        }
        return $nodes;
    }
}
