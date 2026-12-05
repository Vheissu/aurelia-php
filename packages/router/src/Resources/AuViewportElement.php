<?php

declare(strict_types=1);

namespace Aurelia\Router\Resources;

use Aurelia\Kernel\Container;
use Aurelia\Router\RouteContext;
use Aurelia\Router\RouteNode;
use Aurelia\Router\Router;
use Aurelia\Router\ViewportInstruction;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Rendering;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * `<au-viewport>` — claims the route node resolved for its viewport
 * name and hydrates the matched component inside the element. Also
 * resolves viewport/route-config `fallback` for unmatched instructions
 * and the `default` component when nothing claims the viewport.
 */
#[CustomElement(name: 'au-viewport', bindables: ['name', 'usedBy', 'default', 'fallback'])]
final class AuViewportElement
{
    public string $name = \Aurelia\Router\RouteConfig::DEFAULT_VIEWPORT;
    public string $usedBy = '';
    public string $default = '';
    public mixed $fallback = '';

    private readonly ?RouteContext $ctx;

    public function __construct(
        private readonly ?\Dom\Element $element,
        private readonly Container $container,
        private readonly Rendering $rendering,
        private readonly Router $router,
    ) {
        $this->ctx = $container->has(RouteContext::class, true) ? $container->get(RouteContext::class) : null;
    }

    public function binding(Controller $initiator, ?Controller $parent): void
    {
        $ctx = $this->ctx;
        $host = $this->element;
        if ($ctx === null || $host === null) {
            return;
        }

        if ($initiator->session === null) {
            return;
        }
        $node = $ctx->claimNode($this->name, $this->usedBy);
        if ($node !== null) {
            $this->activateNode($node, $initiator);
            return;
        }

        $failed = $ctx->claimFailure($this->name);
        if ($failed !== null) {
            $fallbackNode = $ctx->node !== null
                ? $this->router->resolveFallback($ctx->node, $failed, $this->fallback !== '' ? $this->fallback : null)
                : null;
            if ($fallbackNode !== null) {
                $this->activateNode($fallbackNode, $initiator);
            }
            return;
        }

        // TS feeds `vp.default` (a component reference, '' when unset)
        // through createAndAppendNodes for every unclaimed viewport —
        // '' resolves the empty-path child route if one is configured
        $this->activateDefault($initiator);
    }

    private function activateNode(RouteNode $node, Controller $initiator): void
    {
        $def = $node->component;
        $element = $this->element;
        $session = $initiator->session;
        if (!$def instanceof ElementComponentDefinition || $element === null || $session === null) {
            return;
        }
        $nodeContainer = $node->context->container;
        $router = $this->router;
        $this->rendering->activateRoutedComponent(
            $def,
            $nodeContainer,
            null,
            $initiator,
            $element,
            $session,
            function (Controller $child) use ($router, $node): void {
                $vm = $child->viewModel;
                if ($vm === null) {
                    return;
                }
                $router->runCanLoad($node, $vm, $child->lifecycleHooks);
                $router->runLoading($node, $vm, $child->lifecycleHooks);
            },
        );
    }

    private function activateDefault(Controller $initiator): void
    {
        $ctx = $this->ctx;
        if ($ctx === null || $this->element === null) {
            return;
        }
        // TS feeds `default` through createAndAppendNodes as a plain
        // viewport instruction, so route paths, route ids and component
        // references all resolve via the normal pipeline
        $node = $ctx->node;
        if ($node !== null) {
            $vi = new ViewportInstruction(0, 0, null, $this->default, $this->name, null, []);
            $this->router->createAndAppendNodes($node, $vi);
            $claimed = $ctx->claimNode($this->name, $this->usedBy);
            if ($claimed !== null) {
                $this->activateNode($claimed, $initiator);
                return;
            }
        }
        // PHP extension: resolve a class-string or registered element
        // name directly when the pipeline produced no node
        $def = (class_exists($this->default) ? \Aurelia\Router\RouteMetadata::definitionFor($this->default) : null)
            ?? $ctx->routeConfigContext->resolveElementName($this->default);
        $session = $initiator->session;
        if ($def === null || $session === null) {
            return;
        }
        $container = $ctx->container->createChild();
        \Aurelia\Kernel\Registration::instance(RouteContext::class, $ctx)->register($container);
        $this->rendering->activateRoutedComponent(
            $def,
            $container,
            null,
            $initiator,
            $this->element,
            $session,
            null,
        );
    }
}
