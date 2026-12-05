<?php

declare(strict_types=1);

namespace Aurelia\Router\Resources;

use Aurelia\Kernel\Container;
use Aurelia\Router\RouteContext;
use Aurelia\Router\Router;
use Aurelia\Router\RouterOptions;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\CustomAttribute;

/**
 * `load` custom attribute — generates an internal route href and writes
 * it to the configured attribute (default `href`).
 *
 *   <a load="users/42">
 *   <a load="route: users; params.bind: {id: 42}; attribute: data-href; active.bind: isActive">
 *
 * `route` accepts a route id, path, or component class; `active` is a
 * from-view write-back reflecting whether the instruction is active.
 */
#[CustomAttribute(
    name: 'load',
    bindables: [
        'route' => ['primary' => true],
        'params',
        'attribute',
        'context',
        'active' => ['mode' => 'fromView'],
    ],
)]
final class LoadAttribute
{
    public mixed $route = null;

    /** @var array<string, string>|null */
    public ?array $params = null;

    public string $attribute = 'href';

    public ?RouteContext $context = null;

    public bool $active = false;

    private readonly bool $enabled;
    private readonly ?RouteContext $ctx;
    private readonly ?string $activeClass;

    public function __construct(
        private readonly ?\Dom\Element $element,
        private readonly Container $container,
        private readonly Router $router,
    ) {
        $this->enabled = $element === null
            || (!$element->hasAttribute('external') && !$element->hasAttribute('data-external'));
        $this->ctx = $container->has(RouteContext::class, true) ? $container->get(RouteContext::class) : null;
        $options = $container->has(RouterOptions::class, true) ? $container->get(RouterOptions::class) : null;
        $this->activeClass = $options instanceof RouterOptions ? $options->activeClass : null;
    }

    public function binding(Controller $initiator, ?Controller $parent): void
    {
        $el = $this->element;
        if ($el === null || !$this->enabled || $this->route === null) {
            return;
        }

        $ctx = $this->context ?? $this->ctx;
        $instruction = $this->route;
        if (!is_string($instruction)) {
            $instruction = [
                'component' => $instruction,
                'params' => $this->params ?? [],
            ];
        } elseif ($this->params !== null && $this->params !== []) {
            $instruction = [
                'component' => $instruction,
                'params' => $this->params,
            ];
        }

        $href = $this->router->generateUrl($instruction, $ctx, $this->router->basePath());
        if ($href === '') {
            $el->removeAttribute($this->attribute);
        } else {
            $el->setAttribute($this->attribute, $href);
        }

        $this->active = $this->router->isActive($instruction, $ctx);
        if ($this->activeClass !== null) {
            $this->toggleClass($el, $this->activeClass, $this->active);
        }
    }

    private function toggleClass(\Dom\Element $el, string $class, bool $on): void
    {
        $classes = preg_split('/\s+/', trim((string) $el->getAttribute('class'))) ?: [];
        $classes = array_values(array_filter($classes, fn ($c) => $c !== '' && $c !== $class));
        if ($on) {
            $classes[] = $class;
        }
        if ($classes === []) {
            $el->removeAttribute('class');
        } else {
            $el->setAttribute('class', implode(' ', $classes));
        }
    }
}
