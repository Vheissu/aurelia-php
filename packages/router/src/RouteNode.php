<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * A node in the resolved route tree — port of TS `RouteNode` for the
 * synchronous server-side tree.
 */
final class RouteNode
{
    /** @var list<RouteNode> */
    public array $children = [];

    public ?RouteTree $tree = null;

    /** The hydrated component instance once activated; null until then. */
    public ?object $instance = null;

    /**
     * Controller created ahead of render by `Router::runLoadHooks` —
     * reused by the viewport so canLoad/loading effects and component
     * hydration share one view model instance. Null for nodes prepared
     * at render time (defaults, fallbacks, `\Dom\Element` injectors).
     */
    public ?\Aurelia\RuntimeHtml\Controller $prepared = null;

    /** True while this node (or an ancestor) still wants canLoad run. */
    public bool $hooksRun = false;

    /**
     * @param array<int|string, string|null> $params
     * @param array<int|string, string|list<string>> $queryParams
     * @param array<array-key, mixed> $data
     * @param list<ViewportInstruction> $residue
     */
    public function __construct(
        public readonly string $path,
        public readonly string $finalPath,
        public RouteContext $context,
        public readonly ?ViewportInstruction $instruction,
        public readonly ?ViewportInstruction $originalInstruction,
        public readonly array $params,
        public readonly array $queryParams,
        public readonly ?string $fragment,
        public readonly array $data,
        public readonly string $viewport,
        public readonly ElementComponentDefinition|string|null $component,
        public readonly string|\Closure|null $title,
        public array $residue,
    ) {
    }

    public static function createRoot(RouteContext $context, RouteTree $tree): self
    {
        $node = new self(
            path: '',
            finalPath: '',
            context: $context,
            instruction: null,
            originalInstruction: null,
            params: [],
            queryParams: $tree->queryParams,
            fragment: $tree->fragment,
            data: [],
            viewport: RouteConfig::DEFAULT_VIEWPORT,
            component: null,
            title: null,
            residue: [],
        );
        $node->tree = $tree;
        $context->node = $node;
        return $node;
    }

    public function appendChild(self $child): void
    {
        if (!in_array($child, $this->children, true)) {
            $this->children[] = $child;
        }
        $child->tree = $this->tree;
    }

    public function clearChildren(): void
    {
        $this->children = [];
    }

    /**
     * Merged params for hook invocation: query params underneath route
     * params when `treatQueryAsParameters` is on.
     *
     * @return array<int|string, string|list<string>|null>
     */
    public function getParams(bool $combineQuery): array
    {
        if (!$combineQuery) {
            return $this->params;
        }
        return array_merge($this->flattenQuery($this->queryParams), $this->params);
    }

    /**
     * @param array<int|string, string|list<string>> $query
     * @return array<int|string, string|list<string>>
     */
    private function flattenQuery(array $query): array
    {
        return $query;
    }

    public function computeAbsolutePath(): string
    {
        $path = $this->finalPath;
        $ctx = $this->context;
        while (($parent = $ctx->parent) !== null && ($pnode = $parent->node) !== null) {
            $pp = $pnode->finalPath;
            if ($pp !== '') {
                $path = $pp . ($path !== '' ? '/' . $path : '');
            }
            $ctx = $parent;
        }
        return '/' . $path;
    }

    /**
     * `getTitle`: children's titles first, then this node's own, joined
     * by the separator (TS `RouteNode.getTitle`).
     */
    public function getTitle(string $separator): ?string
    {
        $titles = [];
        foreach ($this->children as $child) {
            $t = $child->getTitle($separator);
            if ($t !== null && $t !== '') {
                $titles[] = $t;
            }
        }
        $own = $this->resolveTitle();
        if ($own !== null && $own !== '') {
            $titles[] = $own;
        }
        return $titles === [] ? null : implode($separator, $titles);
    }

    private function resolveTitle(): ?string
    {
        $title = $this->title;
        if ($title instanceof \Closure) {
            $title = $title($this);
        }
        return is_string($title) ? $title : null;
    }
}
