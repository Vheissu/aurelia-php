<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\Kernel\Container;
use Aurelia\RouteRecognizer\RouteRecognizer;

/**
 * Per-route-node routing context, injectable into routed components —
 * the server port of the TS `RouteContext`. Carries the node's params,
 * parent chain, route config and navigation model, and the pending
 * child nodes awaiting an `<au-viewport>` to claim them.
 */
final class RouteContext
{
    public ?RouteNode $node = null;

    /** The container this context's component is instantiated in. */
    public readonly Container $container;

    /** @var array<string, list<RouteNode>> pending children per viewport */
    public array $pendingChildren = [];

    /**
     * Unmatched instructions awaiting viewport-level fallback resolution.
     *
     * @var list<ViewportInstruction>
     */
    public array $pendingFailures = [];

    public function __construct(
        public readonly ?RouteContext $parent,
        public readonly RouteConfigContext $routeConfigContext,
        Container $container,
    ) {
        $this->container = $container;
    }

    public function isRoot(): bool
    {
        return $this->parent === null;
    }

    /** The route config of this context's component. */
    public function routeConfig(): RouteConfig
    {
        return $this->routeConfigContext->config;
    }

    /** The navigation model of this level (or null when disabled). */
    public function navigationModel(): ?NavigationModel
    {
        return $this->routeConfigContext->navigationModel;
    }

    /**
     * Route params of this node — shorthand for
     * `node->params` merged with query params when
     * `treatQueryAsParameters` is on.
     *
     * @return array<int|string, string|list<string>|null>
     */
    public function params(): array
    {
        return $this->node?->getParams($this->routerOptions()->treatQueryAsParameters) ?? [];
    }

    /**
     * Merged route parameters up the context chain — port of
     * `RouteContext::getRouteParameters`.
     *
     * @param 'child-first'|'parent-first'|'append' $mergeStrategy
     * @return array<int|string, mixed>
     */
    public function routeParameters(?bool $includeQueryParams = null, string $mergeStrategy = 'child-first'): array
    {
        $includeQueryParams ??= $this->routerOptions()->treatQueryAsParameters;
        $preferNearest = $mergeStrategy === 'child-first';
        $append = $mergeStrategy === 'append';

        $aggregated = [];
        $current = $this;
        while ($current !== null) {
            $node = $current->node;
            if ($node !== null) {
                $values = $node->params;
                if ($includeQueryParams) {
                    $values = array_merge($node->queryParams, $values);
                }
                foreach ($values as $key => $value) {
                    if ($append) {
                        $aggregated[$key] ??= [];
                        array_unshift($aggregated[$key], $value);
                    } elseif (!$preferNearest || !array_key_exists($key, $aggregated)) {
                        $aggregated[$key] = $value;
                    }
                }
            }
            $current = $current->parent;
        }
        return $aggregated;
    }

    /**
     * Register a resolved child node for later claiming by an
     * `<au-viewport>` of this context's component.
     */
    public function addPendingChild(RouteNode $node): void
    {
        $this->pendingChildren[$node->viewport === '' ? RouteConfig::DEFAULT_VIEWPORT : $node->viewport][] = $node;
    }

    /**
     * Pop the next pending node for a viewport name; `usedBy` may filter
     * acceptable component element names (comma/space separated list).
     */
    public function claimNode(string $viewport, string $usedBy = ''): ?RouteNode
    {
        $key = $viewport === '' ? RouteConfig::DEFAULT_VIEWPORT : $viewport;
        // ViewportAgent._handles: an agent can serve a node whose
        // requested viewport is 'default' regardless of the agent's own
        // name; an explicitly named node only matches its named agent
        $queue = $this->pendingChildren[$key] ?? [];
        if ($queue === [] && $key !== RouteConfig::DEFAULT_VIEWPORT) {
            $key = RouteConfig::DEFAULT_VIEWPORT;
            $queue = $this->pendingChildren[$key] ?? [];
        }
        if ($queue === []) {
            return null;
        }
        if ($usedBy !== '') {
            $allowed = preg_split('/[\s,]+/', $usedBy) ?: [];
            foreach ($queue as $i => $node) {
                $name = $node->component instanceof \Aurelia\TemplateCompiler\ElementComponentDefinition
                    ? $node->component->name
                    : (is_string($node->component) ? $node->component : '');
                if (in_array($name, $allowed, true)) {
                    array_splice($queue, $i, 1);
                    $this->pendingChildren[$key] = $queue;
                    return $node;
                }
            }
            return null;
        }
        $node = array_shift($queue);
        $this->pendingChildren[$key] = $queue;
        return $node;
    }

    /**
     * Record an instruction that matched no route; the matching
     * `<au-viewport>` resolves viewport/route-config fallbacks at bind.
     */
    public function addPendingFailure(ViewportInstruction $vi): void
    {
        $this->pendingFailures[] = $vi;
    }

    /**
     * Take the oldest pending failure targeting the given viewport.
     */
    public function claimFailure(string $viewport): ?ViewportInstruction
    {
        $key = $viewport === '' ? RouteConfig::DEFAULT_VIEWPORT : $viewport;
        foreach ($this->pendingFailures as $i => $vi) {
            $vp = ($vi->viewport === null || $vi->viewport === '') ? RouteConfig::DEFAULT_VIEWPORT : $vi->viewport;
            // same handle rule as claimNode: a default-named request is
            // served by any viewport, a named one only by its own
            if ($vp === $key || $vp === RouteConfig::DEFAULT_VIEWPORT) {
                array_splice($this->pendingFailures, $i, 1);
                return $vi;
            }
        }
        return null;
    }

    public function hasPendingContent(string $viewport): bool
    {
        $key = $viewport === '' ? RouteConfig::DEFAULT_VIEWPORT : $viewport;
        return ($this->pendingChildren[$key] ?? []) !== [];
    }

    private function routerOptions(): RouterOptions
    {
        /** @var RouterOptions */
        return $this->container->get(RouterOptions::class);
    }
}
