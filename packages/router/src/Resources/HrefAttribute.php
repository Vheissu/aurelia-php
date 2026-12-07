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
 * `href` custom attribute — rewrites internal link hrefs into
 * context-relative route URLs (base path applied). External URLs
 * (`scheme://`, `//`, anything `new URL` would parse absolutely) and
 * `#`-fragments are left untouched; elements marked `external` or
 * `data-external` are ignored entirely.
 */
#[CustomAttribute(name: 'href', noMultiBindings: true, bindables: ['value'])]
final class HrefAttribute
{
    public mixed $value = null;

    private readonly bool $enabled;
    private readonly ?RouteContext $ctx;

    public function __construct(
        private readonly ?\Dom\Element $element,
        private readonly Container $container,
        private readonly Router $router,
    ) {
        $options = $container->has(RouterOptions::class, true) ? $container->get(RouterOptions::class) : null;
        $useHref = !$options instanceof RouterOptions || $options->useHref;

        $enabled = $useHref
            && $element !== null
            && strtolower($element->nodeName) === 'a';
        if ($enabled) {
            // the anchor must target the current window
            $target = $element->getAttribute('target');
            $enabled = $target === null || $target === '' || $target === '_self';
        }
        $this->enabled = $enabled;
        $this->ctx = $container->has(RouteContext::class, true) ? $container->get(RouteContext::class) : null;
    }

    public function binding(Controller $initiator, ?Controller $parent): void
    {
        $el = $this->element;
        if ($el === null) {
            return;
        }
        $value = $this->value;
        if ($value === null || $value === '') {
            $el->removeAttribute('href');
            return;
        }
        if (!$this->enabled || $this->isExternal($el, $value)) {
            $el->setAttribute('href', is_string($value) ? $value : (string) $value);
            return;
        }
        $href = $this->router->generateUrl($value, $this->ctx, $this->router->basePath());
        $el->setAttribute('href', $href);
    }

    private function isExternal(\Dom\Element $el, mixed $value): bool
    {
        if ($el->hasAttribute('external') || $el->hasAttribute('data-external')) {
            return true;
        }
        if (!is_string($value)) {
            return false;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return false;
        }
        if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '?')) {
            return true;
        }
        if (preg_match('/^[a-z][a-z0-9+\-.]*:\/\//i', $trimmed) === 1) {
            return true;
        }
        // URLs parseable without a base (absolute URLs, schemes like
        // mailto:) are external; plain paths throw -> internal
        if (filter_var($trimmed, FILTER_VALIDATE_URL) !== false) {
            return true;
        }
        if (preg_match('/^[a-z][a-z0-9+\-.]*:/i', $trimmed) === 1) {
            // any URI scheme (mailto:, tel:, javascript:…) is external
            return true;
        }
        return false;
    }
}
