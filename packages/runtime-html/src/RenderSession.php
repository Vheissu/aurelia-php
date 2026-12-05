<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Per-render shared state (element -> controllers map for ref bindings,
 * deferred select flushes, element binding metadata). Created per root
 * render; nothing request-bound escapes into statics.
 * @internal
 */
final class RenderSession
{
    /** @var \WeakMap<\Dom\Node, list<Controller>> */
    public \WeakMap $controllers;

    /** @var \WeakMap<\Dom\Element, array{model?: mixed, matcher?: ?callable, value?: mixed}> */
    public \WeakMap $elementMeta;

    /** @var list<array{0: \Dom\Element, 1: mixed}> */
    public array $pendingSelects = [];

    /**
     * Leaf DOM-writing bindings bound during this render, in target
     * order. They evaluate once at flush (after the whole tree has
     * reached `attached`) so state mutated in bound/attaching/attached
     * hooks is visible in the output.
     * @var list<\Aurelia\RuntimeHtml\Binding\Binding>
     */
    public array $pendingBindings = [];

    /** True once the flush phase has drained pending bindings. */
    public bool $flushDone = false;

    /**
     * Root node for portal queries (the document or fragment being
     * rendered into).
     */
    public ?\Dom\Node $rootNode = null;

    /**
     * The document the render targets — cloned templates are imported
     * into it when they came from a different (cache/factory) document.
     */
    public function document(): ?\Dom\Document
    {
        return $this->rootNode->ownerDocument ?? ($this->rootNode instanceof \Dom\Document ? $this->rootNode : null);
    }

    /** @var list<array{0: Controller, 1: string, 2: string, 3: bool}> view, selector, position, strict */
    public array $pendingPortals = [];

    /** @var list<array{0: \Dom\Node, 1: \Dom\Element}> nodes, shadow template — serialized at flush */
    public array $pendingShadows = [];

    public function __construct()
    {
        /** @var \WeakMap<\Dom\Node, list<Controller>> $controllers */
        $controllers = new \WeakMap();
        $this->controllers = $controllers;
        /** @var \WeakMap<\Dom\Element, array{model?: mixed, matcher?: ?callable, value?: mixed}> $elementMeta */
        $elementMeta = new \WeakMap();
        $this->elementMeta = $elementMeta;
    }

    public function attach(Controller $controller, \Dom\Node $node): void
    {
        $list = $this->controllers[$node] ?? [];
        $list[] = $controller;
        $this->controllers[$node] = $list;
    }

    /**
     * @return list<Controller>
     */
    public function controllersFor(\Dom\Node $node): array
    {
        return $this->controllers[$node] ?? [];
    }

    /**
     * @return array{model?: mixed, matcher?: ?callable, value?: mixed}
     */
    public function &meta(\Dom\Element $el): array
    {
        if (!isset($this->elementMeta[$el])) {
            $this->elementMeta[$el] = [];
        }
        $meta = &$this->elementMeta[$el];
        return $meta;
    }

    public function deferSelect(\Dom\Element $select, mixed $value): void
    {
        $this->pendingSelects[] = [$select, $value];
    }

    public function deferBinding(\Aurelia\RuntimeHtml\Binding\Binding $binding): void
    {
        $this->pendingBindings[] = $binding;
    }

    public function deferPortal(Controller $view, string $selector, string $position, bool $strict): void
    {
        $this->pendingPortals[] = [$view, $selector, $position, $strict];
    }

    /** @var list<\Closure(): void> */
    public array $pendingCallbacks = [];

    /**
     * Non-binding leaf DOM writes (e.g. the `t` attribute) deferred to the
     * flush phase. After the flush (e.g. content activated by an
     * `activated` AppTask such as dialogs) the write runs immediately —
     * the session would never drain it otherwise.
     */
    public function deferCallback(\Closure $callback): void
    {
        if ($this->flushDone) {
            $callback();
            return;
        }
        $this->pendingCallbacks[] = $callback;
    }
}
