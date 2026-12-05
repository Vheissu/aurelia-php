<?php

declare(strict_types=1);

namespace Aurelia\Router\Resources;

use Aurelia\Kernel\Container;
use Aurelia\Router\RouteContext;
use Aurelia\Router\Router;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Rendering;

/**
 * `<au-viewport>` — claims the route node resolved for its viewport
 * name and hydrates the matched component inside the element. Also
 * resolves viewport/route-config `fallback` for unmatched instructions
 * and the `default` component when nothing claims the viewport.
 *
 * The claim/fallback/default logic lives in `Router::resolveViewport` —
 * shared with view engines' `viewport()` (e.g. Twig).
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
        if ($ctx === null || $host === null || $initiator->session === null) {
            return;
        }
        $resolution = $this->router->resolveViewport($ctx, $this->name, $this->usedBy, $this->default, $this->fallback);
        if ($resolution === null) {
            return;
        }
        $this->rendering->activateRoutedComponent(
            $resolution->definition,
            $resolution->container,
            null,
            $initiator,
            $host,
            $initiator->session,
            $resolution->beforeBind,
            $resolution->prepared,
        );
    }
}
