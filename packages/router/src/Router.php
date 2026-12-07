<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\RouteRecognizer\ConfigurableRoute;
use Aurelia\RouteRecognizer\Endpoint;
use Aurelia\RouteRecognizer\RecognizedRoute;
use Aurelia\RouteRecognizer\RouteRecognizer;
use Aurelia\RuntimeHtml\Rendering;
use Aurelia\RuntimeHtml\Request;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * Server-side router: resolves the request path into a route tree of
 * RouteNodes ahead of rendering; `<au-viewport>` elements claim the
 * nodes during binding.
 *
 * Sync port of the TS router's `createAndAppendNodes` /
 * `createConfiguredNode` / `createFallbackNode` pipeline (async,
 * lazy-loading and transition-plan machinery omitted — the tree is
 * built once per request).
 */
final class Router
{
    private ?RouteTree $currentTree = null;
    private string $basePath = '/';

    public function __construct(
        public readonly RouterOptions $options,
        private readonly Container $rootContainer,
    ) {
    }

    public static function create(Container $container): self
    {
        $options = $container->has(RouterOptions::class, true)
            ? $container->get(RouterOptions::class)
            : new RouterOptions();
        /** @var RouterOptions $options */
        return new self($options, $container);
    }

    /**
     * Resolve a request into a route tree.
     *
     * @param string $basePath Resolved deployment base ('/' or '/app')
     */
    public function resolve(Request $request, Container $container, ElementComponentDefinition $rootDef, string $basePath): RouteResolution
    {
        $rootConfig = RouteMetadata::getRouteConfig($rootDef) ?? RouteConfig::create('', $rootDef);
        $configCtx = new RouteConfigContext(null, $rootDef, $rootConfig, $this->rootContainer, $this->options);
        $rootCtx = new RouteContext(null, $configCtx, $container);
        Registration::instance(RouteContext::class, $rootCtx)->register($container);

        $path = $request->path;
        $fragment = null;
        $query = $request->query;
        if (($h = strpos($path, '#')) !== false) {
            $fragment = substr($path, $h + 1);
            $path = substr($path, 0, $h);
        }
        if (($q = strpos($path, '?')) !== false) {
            $extra = [];
            parse_str(substr($path, $q + 1), $extra);
            $query = array_merge($query, $extra);
            $path = substr($path, 0, $q);
        }
        $normalizedQuery = [];
        foreach ($query as $k => $v) {
            if (is_array($v)) {
                $list = [];
                foreach ($v as $vv) {
                    if (is_scalar($vv)) {
                        $list[] = (string) $vv;
                    }
                }
                $normalizedQuery[$k] = $list;
            } elseif (is_scalar($v)) {
                $normalizedQuery[$k] = (string) $v;
            }
        }
        $query = $normalizedQuery;
        $base = rtrim($basePath, '/');
        if ($base !== '' && $base !== '/' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        } elseif ($base !== '' && $path === $base) {
            $path = '/';
        }
        $path = ltrim($path, '/');

        $tree = new RouteTree($this->options, true, $query, $fragment);
        $root = RouteNode::createRoot($rootCtx, $tree);
        $tree->root = $root;

        $expr = RouteExpression::parse($path, $query, $fragment);
        foreach ($expr->toInstructions() as $vi) {
            $this->createAndAppendNodes($root, $vi);
        }

        // refresh nav-model active flags for every context in the tree
        $seen = [];
        foreach ($tree->allNodes() as $n) {
            $rcc = $n->context->routeConfigContext;
            if (isset($seen[spl_object_id($rcc)])) {
                continue;
            }
            $seen[spl_object_id($rcc)] = true;
            $rcc->navigationModel?->setIsActive($tree, $rcc);
        }

        $this->currentTree = $tree;
        $this->basePath = $basePath;
        return new RouteResolution($tree, $rootCtx, $basePath, $path);
    }

    /** The tree of the last resolved navigation (request-scoped). */
    public function currentTree(): ?RouteTree
    {
        return $this->currentTree;
    }

    /** The resolved deployment base path of the current request. */
    public function basePath(): string
    {
        return $this->basePath;
    }

    /**
     * Abort handling with a redirect response — usable from hooks,
     * components or app code while `handle()` runs.
     *
     * @param mixed $instruction Path string or instruction
     */
    public function redirect(mixed $instruction, int $status = 302): never
    {
        $location = is_string($instruction)
            ? $this->qualifyUrl($instruction)
            : $this->generateUrl($instruction, null, $this->basePath);
        throw new RedirectException($location, $status);
    }

    // ------------------------------------------------------------------
    // Route tree construction — port of createAndAppendNodes et al.
    // ------------------------------------------------------------------

    /** @internal */
    public function createAndAppendNodes(RouteNode $node, ViewportInstruction $vi): void
    {
        $component = $vi->component;

        if (is_string($component)) {
            if ($component === '..' || $component === '.') {
                if ($component === '..') {
                    $node = $node->context->parent->node ?? $node;
                    $node->clearChildren();
                }
                foreach ($vi->children as $child) {
                    $this->createAndAppendNodes($node, $child);
                }
                return;
            }

            $ctx = $node->context;
            $originalVi = $vi->cloneInstruction();
            $rr = $vi->recognizedRoute;
            if ($rr !== null) {
                $this->appendNode($node, $this->createConfiguredNode($node, $vi, $rr, $originalVi));
                return;
            }

            // no children: try a route-id / path generation lookup first
            if ($vi->children === []) {
                $result = $ctx->routeConfigContext->generateViewportInstruction(
                    new ViewportInstruction($vi->open, $vi->close, null, $component, $vi->viewport, $vi->params, []),
                    $node->instruction?->recognizedRoute?->route->endpoint->route->path,
                );
                if ($result !== null) {
                    $node->tree?->mergeQuery($result['query']);
                    $newVi = $result['vi'];
                    array_push($newVi->children, ...$vi->children);
                    $rr = $newVi->recognizedRoute;
                    if ($rr === null) {
                        $this->createFallbackNode($vi, $node);
                        return;
                    }
                    $this->appendNode($node, $this->createConfiguredNode($node, $newVi, $rr, $vi));
                    return;
                }
            }

            // collapse a chain of single string children into one path
            $collapse = 0;
            $path = $component;
            $cur = $vi;
            /** @var list<ViewportInstruction> $collapsedChildren */
            $collapsedChildren = [];
            while (count($cur->children) === 1) {
                $cur = $cur->children[0];
                if (is_string($cur->component)) {
                    ++$collapse;
                    $path = "{$path}/{$cur->component}";
                    $collapsedChildren[] = $cur;
                } else {
                    break;
                }
            }

            $recognized = $ctx->routeConfigContext->recognize($path, false, $this->pathFromRoot($node));
            $rr = $recognized[0] ?? null;
            /** @var list<MatchedRoute> $childrenRoutes */
            $childrenRoutes = $recognized !== null ? array_slice($recognized, 1) : [];
            $residue = $rr?->residue;
            $noResidue = $residue === null;

            if ($rr === null || $residue === $path) {
                // try a route-id lookup before falling back
                $eager = $ctx->routeConfigContext->generateViewportInstruction(
                    new ViewportInstruction($vi->open, $vi->close, null, $component, $vi->viewport, $vi->params, $vi->children),
                    $node->instruction?->recognizedRoute?->route->endpoint->route->path,
                );
                if ($eager !== null) {
                    $node->tree?->mergeQuery($eager['query']);
                    $rr = $eager['vi']->recognizedRoute;
                    if ($rr === null) {
                        $this->createFallbackNode($vi, $node);
                        return;
                    }
                    $this->appendNode($node, $this->createConfiguredNode($node, $eager['vi'], $rr, $vi));
                    return;
                }
                $handler = $rr?->route->endpoint->route->handler;
                $routes = $handler instanceof RouteConfig ? $handler->routes : null;
                if ($rr === null || $routes === []) {
                    $this->createFallbackNode($vi, $node);
                    return;
                }
                // matched a component with child routes: let the child
                // context deal with the residue below
            }

            $rr->residue = null;
            $vi->component = $noResidue ? $path : substr($path, 0, -(strlen($residue) + 1));

            if (count($childrenRoutes) > 0) {
                // rebuild children bottom-up from the recognized chain,
                // propagating viewports from collapsed children
                $childVi = null;
                for ($i = count($childrenRoutes) - 1, $j = $collapse; $i >= 0; --$i) {
                    $recognizedRoute = $childrenRoutes[$i];
                    $comp = $recognizedRoute->route->path;
                    $rrResidue = $recognizedRoute->residue;
                    $hasResidue = $rrResidue !== null && $rrResidue !== '';

                    $collapsedChildVi = $collapsedChildren[--$j] ?? null;
                    $viewport = null;
                    if ($collapsedChildVi !== null) {
                        $viewport = $collapsedChildVi->viewport;

                        $inputPath = (string) $collapsedChildVi->component;
                        $matched = $comp . ($hasResidue ? "/{$rrResidue}" : '');
                        while ($matched !== $inputPath && $j >= 0) {
                            if (--$j < 0) {
                                break;
                            }
                            $prev = $collapsedChildren[$j];
                            $inputPath = ((string) $prev->component) . "/{$inputPath}";
                        }
                    }

                    $childVi = new ViewportInstruction(
                        0,
                        0,
                        $recognizedRoute,
                        $comp,
                        $viewport,
                        null,
                        $childVi !== null
                            ? [$childVi]
                            : ($hasResidue ? [ViewportInstruction::create($rrResidue)] : []),
                    );
                }
                $vi->children = array_values(array_filter(
                    $vi->children,
                    fn ($c) => !is_string($c->component),
                ));
                array_unshift($vi->children, $childVi);
            } else {
                $addResidue = !$noResidue;
                for ($i = 0; $i < $collapse; ++$i) {
                    $child = $vi->children[0] ?? null;
                    if ($child === null) {
                        break;
                    }
                    if ($residue !== null && str_starts_with($residue, (string) $child->component)) {
                        $addResidue = false;
                        break;
                    }
                    $vi->viewport = $child->viewport;
                    $vi->children = $child->children;
                }
                if ($addResidue && $residue !== null) {
                    array_unshift($vi->children, ViewportInstruction::create($residue));
                }
            }
            $vi->recognizedRoute = $rr;
            $this->appendNode($node, $this->createConfiguredNode($node, $vi, $rr, $originalVi));
            return;
        }

        // non-string component (class-string, definition, instance)
        $this->createNodeFromComponentInstruction($node, $vi);
    }

    private function createNodeFromComponentInstruction(RouteNode $node, ViewportInstruction $vi): void
    {
        $ctx = $node->context;
        $ced = $this->resolveComponentDefinition($vi->component, $ctx);
        $result = $ctx->routeConfigContext->generateViewportInstruction(
            new ViewportInstruction($vi->open, $vi->close, null, $ced ?? $vi->component, $vi->viewport, $vi->params, $vi->children),
            $node->instruction?->recognizedRoute?->route->endpoint->route->path,
        );
        if ($result === null) {
            $this->createFallbackNode($vi, $node);
            return;
        }
        $node->tree?->mergeQuery($result['query']);
        $newVi = $result['vi'];
        $rr = $newVi->recognizedRoute;
        if ($rr === null) {
            $this->createFallbackNode($vi, $node);
            return;
        }
        $this->appendNode($node, $this->createConfiguredNode($node, $newVi, $rr, $vi));
    }

    /**
     * Record an unmatched instruction for viewport-level fallback
     * resolution at bind time.
     */
    private function createFallbackNode(ViewportInstruction $vi, RouteNode $node): void
    {
        if ($vi->component === '' || $vi->component === null) {
            return;
        }
        if ($node->tree !== null) {
            $node->tree->hasUnmatched = true;
        }
        $node->context->addPendingFailure($vi);
    }

    /**
     * Resolve a fallback component for a failed instruction — invoked
     * by `<au-viewport>` at bind time so viewport-level `fallback`
     * takes precedence over the route-config fallback.
     *
     * @return RouteNode|null the node to render, or null when no
     *         fallback exists
     */
    public function resolveFallback(RouteNode $node, ViewportInstruction $vi, mixed $viewportFallback = null): ?RouteNode
    {
        $ctx = $node->context;
        $fallback = $viewportFallback;
        if ($fallback instanceof \Closure) {
            $fallback = $fallback($vi, $node, $ctx);
        }
        if ($fallback === null || $fallback === '') {
            $fallback = $ctx->routeConfigContext->config->getFallback($vi, $node, $ctx);
        }
        if ($fallback === null || $fallback === '') {
            return null;
        }
        if ($node->tree !== null) {
            $node->tree->usedFallback = true;
        }

        if (is_string($fallback) && !class_exists($fallback)) {
            // route id first, then a recognizable path
            foreach ($ctx->routeConfigContext->childRoutes as $rd) {
                if ($rd->id === $fallback) {
                    return $this->createFallbackRouteNode($rd, $node, $vi);
                }
            }
            $recognized = $ctx->routeConfigContext->recognize($fallback, true);
            $rr = $recognized[0] ?? null;
            if ($rr !== null && $rr->residue !== $fallback) {
                $nvi = new ViewportInstruction(0, 0, $rr, $fallback, $vi->viewport, null, []);
                return $this->createConfiguredNode($node, $nvi, $rr, null);
            }
        }

        // treat as a component reference
        $rc = $ctx->routeConfigContext->resolveRouteConfiguration($fallback, $ctx->routeConfigContext->config);
        if ($rc === null && is_string($fallback) && class_exists($fallback)) {
            $rc = RouteConfig::create('', $fallback);
        }
        if ($rc === null) {
            return null;
        }
        return $this->createFallbackRouteNode($rc, $node, $vi);
    }

    /**
     * Build a node for a fallback RouteConfig without parameters —
     * port of `createFallbackNode`'s inner `createNode`.
     */
    private function createFallbackRouteNode(RouteConfig $rc, RouteNode $node, ViewportInstruction $vi): RouteNode
    {
        $rr = new MatchedRoute(
            new RecognizedRoute(
                new Endpoint(new ConfigurableRoute($rc->paths()[0] ?? '', $rc->caseSensitive, $rc), []),
                $rc->paths()[0] ?? '',
                [],
            ),
            null,
        );
        // the rest of the unmatched path is dropped
        $nvi = new ViewportInstruction(0, 0, $rr, $vi->component, $vi->viewport, null, []);
        return $this->createConfiguredNode($node, $nvi, $rr, null, $rr->route->endpoint->route);
    }

    /** @internal */
    public function appendNode(RouteNode $node, RouteNode $childNode): void
    {
        $node->appendChild($childNode);
        $node->context->addPendingChild($childNode);
    }

    /**
     * Resolve what a viewport should render — the claim/fallback/default
     * logic shared by `<au-viewport>` (DOM) and view engines (string).
     *
     * Order: pending route node for the viewport → pending failure →
     * viewport/route-config fallback → `default` component (route path,
     * route id, class or element name). Returns null when nothing claims
     * the viewport.
     */
    public function resolveViewport(
        RouteContext $ctx,
        string $name,
        string $usedBy = '',
        string $default = '',
        mixed $fallback = '',
    ): ?ViewportResolution {
        $node = $ctx->claimNode($name, $usedBy);
        if ($node === null) {
            $failed = $ctx->claimFailure($name);
            if ($failed !== null) {
                $node = $ctx->node !== null
                    ? $this->resolveFallback($ctx->node, $failed, $fallback !== '' ? $fallback : null)
                    : null;
                if ($node === null) {
                    return null;
                }
            } else {
                // TS feeds `default` through createAndAppendNodes as a
                // plain viewport instruction, so route paths, route ids
                // and component references resolve via the pipeline
                $node = $ctx->node;
                if ($node !== null) {
                    $vi = new ViewportInstruction(0, 0, null, $default, $name, null, []);
                    $this->createAndAppendNodes($node, $vi);
                    $node = $ctx->claimNode($name, $usedBy);
                }
                if ($node === null) {
                    // PHP extension: resolve a class-string or registered
                    // element name directly when the pipeline produced none
                    $def = (class_exists($default) ? RouteMetadata::definitionFor($default) : null)
                        ?? $ctx->routeConfigContext->resolveElementName($default);
                    if ($def === null) {
                        return null;
                    }
                    $container = $ctx->container->createChild();
                    \Aurelia\Kernel\Registration::instance(RouteContext::class, $ctx)->register($container);
                    return new ViewportResolution($def, $container, null);
                }
            }
        }

        $def = $node->component;
        if (!$def instanceof ElementComponentDefinition) {
            return null;
        }
        $router = $this;
        return new ViewportResolution(
            $def,
            $node->context->container,
            function (\Aurelia\RuntimeHtml\Controller $child) use ($router, $node): void {
                $vm = $child->viewModel;
                if ($vm === null) {
                    return;
                }
                $router->runCanLoad($node, $vm, $child->lifecycleHooks);
                $router->runLoading($node, $vm, $child->lifecycleHooks);
            },
            $node->prepared,
        );
    }

    /**
     * Run `canLoad` (all nodes, top-down) then `loading` (all nodes,
     * top-down) for the components the current URL resolved — before
     * anything renders, so markup before the viewport sees the state
     * hooks set. Each node is prepared (controller + view model built)
     * and the controller is stashed on the node for the viewport to
     * reuse. Nodes that cannot be prepared (e.g. view models injecting
     * `\Dom\Element`) keep render-time hooks, as do their descendants.
     */
    public function runLoadHooks(RouteTree $tree, Rendering $rendering): void
    {
        $prepared = [];
        $walk = function (RouteNode $node) use (&$walk, &$prepared, $rendering): void {
            foreach ($node->children as $child) {
                $def = $child->component;
                $ctrl = $def instanceof ElementComponentDefinition
                    ? $rendering->prepareRoutedComponent($def, $child->context->container)
                    : null;
                if ($ctrl === null) {
                    continue; // descendants stay render-time as well
                }
                $child->prepared = $ctrl;
                $prepared[] = [$child, $ctrl];
                $walk($child);
            }
        };
        if ($tree->root !== null) {
            $walk($tree->root);
        }
        foreach ($prepared as [$node, $ctrl]) {
            $vm = $ctrl->viewModel;
            if ($vm !== null) {
                $this->runCanLoad($node, $vm, $ctrl->lifecycleHooks);
            }
        }
        foreach ($prepared as [$node, $ctrl]) {
            $vm = $ctrl->viewModel;
            if ($vm !== null) {
                $this->runLoading($node, $vm, $ctrl->lifecycleHooks);
            }
        }
    }

    /**
     * Port of `createConfiguredNode` (sync): builds the node's own
     * routing context and node; handles `redirectTo` rewrites.
     *
     * @param ConfigurableRoute<RouteConfig>|null $route
     */
    private function createConfiguredNode(
        RouteNode $node,
        ViewportInstruction $vi,
        MatchedRoute $rr,
        ?ViewportInstruction $originalVi,
        ?ConfigurableRoute $route = null,
        int $redirectDepth = 0,
    ): RouteNode {
        $route ??= $rr->route->endpoint->route;
        $ctx = $node->context;
        $handler = $route->handler;

        if ($handler->redirectTo === null) {
            $vpName = ($vi->viewport !== null && $vi->viewport !== '') ? $vi->viewport : $handler->viewport;
            $ced = $this->resolveComponentDefinition($handler->component, $ctx);
            if ($ced === null) {
                throw new RouterException("Could not resolve the component for route '{$handler->id}'.");
            }
            if (($vi->viewport === null || $vi->viewport === '')) {
                $vi->viewport = $vpName;
            }

            $childConfigCtx = new RouteConfigContext(
                $ctx->routeConfigContext,
                $ced,
                $handler,
                $this->rootContainer,
                $this->options,
            );
            $childContainer = $ctx->container->createChild();
            $childCtx = new RouteContext($ctx, $childConfigCtx, $childContainer);
            Registration::instance(RouteContext::class, $childCtx)->register($childContainer);

            $params = $rr->route->params;
            unset($params[RouteRecognizer::RESIDUE]);

            $childNode = new RouteNode(
                path: $rr->route->endpoint->route->path,
                finalPath: $route->path,
                context: $childCtx,
                instruction: $vi,
                originalInstruction: $originalVi,
                params: $params,
                queryParams: $node->tree->queryParams ?? [],
                fragment: $node->tree?->fragment,
                data: $handler->data,
                viewport: $vpName,
                component: $ced,
                title: $handler->title,
                residue: [...$vi->children],
            );
            $childCtx->node = $childNode;
            $childNode->tree = $node->tree;

            // continue resolving this instruction's children in the
            // new node's context
            foreach ($vi->children as $childVi) {
                $this->createAndAppendNodes($childNode, $childVi);
            }
            return $childNode;
        }

        if ($redirectDepth >= 10) {
            throw new RouterException("Redirect loop detected for route '{$route->path}' -> '{$handler->redirectTo}'.");
        }

        // redirectTo: migrate dynamic segments then re-recognize
        $origSegs = $this->flattenSegments($route->path);
        $redirSegs = $this->flattenSegments($handler->redirectTo);
        $newSegs = [];
        $origCount = count($origSegs);
        $redirCount = count($redirSegs);
        $max = max($origCount, $redirCount);
        for ($i = 0; $i < $max; ++$i) {
            $origSeg = $i < $origCount ? $origSegs[$i] : null;
            $redirSeg = $i < $redirCount ? $redirSegs[$i] : null;
            if ($redirSeg === null) {
                continue;
            }
            if ($redirSeg->component->isDynamic && ($origSeg?->component->isDynamic ?? false)) {
                $newSegs[] = (string) ($rr->route->params[$redirSeg->component->parameterName] ?? '');
            } else {
                $newSegs[] = $redirSeg->component->name;
            }
        }
        $newPath = implode('/', array_filter($newSegs, fn ($s) => $s !== ''));

        $redirRecognized = $ctx->routeConfigContext->recognize($newPath);
        $redirRR = $redirRecognized[0] ?? null;
        if ($redirRR === null) {
            throw new UnknownRouteException("The redirectTo '{$handler->redirectTo}' resolved to '{$newPath}' which matches no route at '{$ctx->routeConfigContext->friendlyPath}'.");
        }

        $nvi = new ViewportInstruction(
            $vi->open,
            $vi->close,
            $redirRR,
            $newPath,
            $vi->viewport,
            null,
            $vi->children,
        );
        return $this->createConfiguredNode($node, $nvi, $redirRR, $originalVi, null, $redirectDepth + 1);
    }

    /**
     * Flatten a route path into its segment expressions — used for
     * `redirectTo` parameter migration.
     *
     * @return list<SegmentExpression>
     */
    private function flattenSegments(string $path): array
    {
        if ($path === '') {
            return [];
        }
        $expr = RouteExpression::parse($path);
        $root = $expr->root;
        $segs = [];
        $cur = $root;
        while (true) {
            if ($cur instanceof SegmentExpression) {
                $segs[] = $cur;
                break;
            }
            if ($cur instanceof ScopedSegmentExpression) {
                if ($cur->left instanceof SegmentExpression) {
                    $segs[] = $cur->left;
                    $cur = $cur->right;
                    continue;
                }
                throw new RouterException("redirectTo path '{$path}' is too complex for parameter migration.");
            }
            throw new RouterException("redirectTo path '{$path}' is too complex for parameter migration.");
        }
        return $segs;
    }

    /**
     * The chain of recognized routes from the root to this node — the
     * `relativeTo` argument for nested recognition.
     *
     * @return list<RecognizedRoute<RouteConfig>>|null
     */
    private function pathFromRoot(RouteNode $node): ?array
    {
        // RouteNode.pathFromRoot is only populated under eager loading;
        // lazy mode always recognizes the child path plainly
        if (!$node->context->routeConfigContext->options->useEagerLoading) {
            return null;
        }
        $chain = [];
        $ctx = $node->context;
        while (($n = $ctx->node) !== null && !$ctx->isRoot()) {
            $rr = $n->instruction?->recognizedRoute;
            if ($rr !== null) {
                array_unshift($chain, $rr->route);
            }
            $ctx = $ctx->parent;
            if ($ctx === null) {
                break;
            }
        }
        return $chain === [] ? null : $chain;
    }

    /**
     * Resolve a routeable component reference to its element
     * definition: class-string, instance, definition or element name.
     */
    public function resolveComponentDefinition(mixed $component, RouteContext $ctx): ?ElementComponentDefinition
    {
        return RouteMetadata::definitionFor($component)
            ?? $ctx->routeConfigContext->resolveElementName($component);
    }

    // ------------------------------------------------------------------
    // Hooks + URL generation
    // ------------------------------------------------------------------

    /**
     * Invoke `canLoad` hooks (hook classes first, then the component),
     * before the component binds. Called by `<au-viewport>` when
     * activating a node.
     *
     * @param list<object> $lifecycleHooks
     */
    public function runCanLoad(RouteNode $node, object $vm, array $lifecycleHooks): void
    {
        if ($node->hooksRun) {
            return;
        }
        $params = $node->getParams($this->options->treatQueryAsParameters);
        $current = null; // single-request render: no previous tree
        foreach ($lifecycleHooks as $hook) {
            if (!method_exists($hook, 'canLoad')) {
                continue;
            }
            $ret = $hook->canLoad($vm, $params, $node, $current);
            $this->handleGuardResult($ret);
        }
        if (method_exists($vm, 'canLoad')) {
            $ret = $vm->canLoad($params, $node, $current);
            $this->handleGuardResult($ret);
        }
    }

    /**
     * Invoke `loading` hooks after canLoad succeeded.
     *
     * @param list<object> $lifecycleHooks
     */
    public function runLoading(RouteNode $node, object $vm, array $lifecycleHooks): void
    {
        if ($node->hooksRun) {
            return;
        }
        $node->hooksRun = true;
        $params = $node->getParams($this->options->treatQueryAsParameters);
        foreach ($lifecycleHooks as $hook) {
            if (method_exists($hook, 'loading')) {
                $hook->loading($vm, $params, $node, null);
            }
        }
        if (method_exists($vm, 'loading')) {
            $vm->loading($params, $node, null);
        }
    }

    private function handleGuardResult(mixed $ret): void
    {
        if ($ret === null || $ret === true) {
            return;
        }
        if ($ret === false) {
            throw new NavigationDeniedException();
        }
        // string / instruction → redirect
        throw new RedirectException(
            is_string($ret) ? $this->qualifyUrl($ret) : $this->generateUrl($ret, null, $this->basePath),
            302,
        );
    }

    /**
     * Generate a URL for an instruction — route-id/path/class
     * resolution like `load`, context-relative like `href`.
     *
     * @param mixed $instruction string path/route-id, or
     *        array{component, params, viewport, children}
     */
    public function generateUrl(mixed $instruction, ?RouteContext $ctx, ?string $basePath): string
    {
        $basePath ??= '/';
        $ctx ??= $this->currentTree?->root?->context;

        if (is_string($instruction)) {
            // normalizeInstruction: '/' rebases to the root route
            // context, '../' to parent contexts, './' stays
            $component = $instruction;
            if ($ctx !== null) {
                if (str_starts_with($component, '/')) {
                    while ($ctx->parent !== null) {
                        $ctx = $ctx->parent;
                    }
                    $component = substr($component, 1);
                } elseif (str_starts_with($component, '../')) {
                    while (str_starts_with($component, '../')) {
                        $component = substr($component, 3);
                        $ctx = $ctx->parent ?? $ctx;
                    }
                } elseif (str_starts_with($component, './')) {
                    $component = substr($component, 2);
                }
            }
            // scalar strings are parsed as route expressions; route-id
            // lookup only applies to the viewport-instruction form
            $fragment = null;
            $query = [];
            if (($h = strpos($component, '#')) !== false) {
                $fragment = substr($component, $h + 1);
                $component = substr($component, 0, $h);
            }
            if (($q = strpos($component, '?')) !== false) {
                parse_str(substr($component, $q + 1), $rawQuery);
                foreach ($rawQuery as $k => $v) {
                    if (is_array($v)) {
                        $flat = [];
                        array_walk_recursive($v, static function (mixed $x) use (&$flat): void {
                            $flat[] = (string) $x;
                        });
                        $query[$k] = $flat;
                    } else {
                        $query[$k] = $v;
                    }
                }
                $component = substr($component, 0, $q);
            }
            $expr = RouteExpression::parse(ltrim($component, '/'), $query, $fragment);
            $url = $this->joinUrl($ctx, $expr->toInstructions(), $expr->queryParams, $expr->fragment);
        } else {
            $vi = $instruction instanceof ViewportInstruction ? $instruction : ViewportInstruction::create($instruction);
            if (is_string($vi->component) && $ctx !== null) {
                if (str_starts_with($vi->component, '/')) {
                    while ($ctx->parent !== null) {
                        $ctx = $ctx->parent;
                    }
                    $vi->component = substr($vi->component, 1);
                } elseif (str_starts_with($vi->component, '../')) {
                    while (str_starts_with($vi->component, '../')) {
                        $vi->component = substr($vi->component, 3);
                        $ctx = $ctx->parent ?? $ctx;
                    }
                } elseif (str_starts_with($vi->component, './')) {
                    $vi->component = substr($vi->component, 2);
                }
            }
            // route-id/component lookups climb the context chain; the
            // URL is built relative to the context where it resolved —
            // never combine the current context's ancestor prefix with
            // an ancestor-resolved route
            $generated = null;
            $resolvedCtx = null;
            for ($c = $ctx; $c !== null && $generated === null; $c = $c->parent) {
                $generated = $c->routeConfigContext->generateViewportInstruction($vi, null);
                if ($generated !== null) {
                    $resolvedCtx = $c;
                }
            }
            $url = $generated !== null
                ? $this->joinUrl($resolvedCtx, [$generated['vi']], $generated['query'], null)
                : $this->joinUrl($ctx, [$vi], [], null);
        }

        return rtrim($basePath, '/') . ($url === '' ? '/' : (str_starts_with($url, '/') ? $url : '/' . $url));
    }

    /**
     * Serialize instructions into a context-relative URL path —
     * parent route paths prepend, matching TS `toUrl`.
     *
     * @param list<ViewportInstruction> $instructions
     * @param array<int|string, string|list<string>> $query
     */
    private function joinUrl(?RouteContext $ctx, array $instructions, array $query, ?string $fragment): string
    {
        $parentPath = '';
        $parentPaths = [];
        $current = $ctx;
        while ($current !== null && !$current->routeConfigContext->isRoot()) {
            $n = $current->node;
            if ($n !== null) {
                array_unshift($parentPaths, $n->instruction?->recognizedRoute?->route->path ?? (is_string($n->instruction?->component) ? $n->instruction->component : ''));
            }
            $current = $current->parent;
        }
        $parentPath = implode('/', array_values(array_filter($parentPaths, fn ($p) => $p !== '')));

        $currentPath = implode('+', array_map(fn ($i) => $i->toUrlComponent(), $instructions));
        $path = $parentPath !== '' ? "{$parentPath}/{$currentPath}" : $currentPath;

        if ($query !== []) {
            $qs = http_build_query($query);
            if ($qs !== '') {
                $path .= '?' . $qs;
            }
        }
        if ($fragment !== null && $fragment !== '') {
            $path .= '#' . $fragment;
        }
        return $path;
    }

    /**
     * Whether a generated instruction is active — the canonical URL is
     * the same as, or a path-segment prefix of, the current path.
     */
    public function isActive(mixed $instruction, ?RouteContext $ctx): bool
    {
        if ($this->currentTree === null) {
            return false;
        }
        $url = $this->generateUrl($instruction, $ctx, '/');
        $current = $this->currentTree->toPath();
        $url = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $current = ltrim($current, '/');
        return $current === $url || str_starts_with($current, $url . '/');
    }

    /**
     * Qualify a path with the base path (for redirect locations).
     */
    private function qualifyUrl(string $path): string
    {
        if ($path === '') {
            return '/';
        }
        if (str_contains($path, '://') || str_starts_with($path, '#')) {
            return $path;
        }
        $base = rtrim($this->basePath, '/');
        if (str_starts_with($path, '/')) {
            return $base . $path;
        }
        return $base . '/' . $path;
    }
}
