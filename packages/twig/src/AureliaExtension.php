<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Aurelia\Kernel\Container;
use Aurelia\Router\RouteContext;
use Aurelia\Router\Router;
use Aurelia\Router\ViewportInstruction;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\Definitions;
use Aurelia\RuntimeHtml\HtmlOnlyElement;
use Aurelia\RuntimeHtml\Rendering;
use Aurelia\RuntimeHtml\ResourceResolver;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

use function Aurelia\Kernel\camelCase;

/**
 * Aurelia helpers exposed to Twig templates:
 *
 *  - `au_element` / `au_slot` / `au_viewport` / `au_compose` — emitted by
 *    the pre-lexer for component tags, slot outlets, viewports and
 *    dynamic composition
 *  - `slot(name)` / `has_slot(name)` — read projected slot content
 *  - `path` / `is_active` / `viewport` — router helpers (present only
 *    when aurelia/router is installed)
 *  - `errors(...)` / `state(...)` — validation + state helpers, present
 *    only when those packages are installed
 *  - every registered value converter becomes a filter (`| upper`),
 *    including converters discovered or registered after the
 *    environment is built (undefined-filter callback); `| sanitize`
 *    is the only HTML-safe filter
 */
final class AureliaExtension extends AbstractExtension
{
    /**
     * Host-side attribute names that never become props on
     * template-only elements.
     */
    private const array HOST_ATTRS = ['class' => true, 'id' => true, 'style' => true];

    public function __construct(
        private readonly Container $container,
    ) {
    }

    public function getFunctions(): array
    {
        $fns = [
            new TwigFunction('au_element', $this->auElement(...), ['needs_context' => true, 'is_safe' => ['html']]),
            new TwigFunction('au_slot', $this->auSlot(...), ['needs_context' => true, 'is_safe' => ['html']]),
            new TwigFunction('au_compose', $this->auCompose(...), ['needs_context' => true, 'is_safe' => ['html']]),
            new TwigFunction('slot', $this->slot(...), ['needs_context' => true, 'is_safe' => ['html']]),
            new TwigFunction('has_slot', $this->hasSlot(...), ['needs_context' => true]),
        ];
        if (class_exists(Router::class)) {
            $fns[] = new TwigFunction('au_viewport', $this->auViewport(...), ['needs_context' => true, 'is_safe' => ['html']]);
            $fns[] = new TwigFunction('viewport', $this->viewport(...), ['needs_context' => true, 'is_safe' => ['html']]);
            $fns[] = new TwigFunction('path', $this->path(...), ['needs_context' => true]);
            $fns[] = new TwigFunction('is_active', $this->isActive(...), ['needs_context' => true]);
        }
        if (class_exists(\Aurelia\ValidationHtml\ValidationController::class)) {
            $fns[] = new TwigFunction('errors', $this->errors(...), ['needs_context' => true]);
        }
        if (class_exists(\Aurelia\State\Store::class)) {
            $fns[] = new TwigFunction('state', $this->state(...), ['needs_context' => true]);
        }
        return $fns;
    }

    // ------------------------------------------------------------------
    // context helpers

    /** @param array<string, mixed> $context */
    private function au(array $context): AuContext
    {
        $au = $context['_au'] ?? null;
        if (!$au instanceof AuContext) {
            throw TwigException::create(TwigError::MissingRenderContext);
        }
        return $au;
    }

    private function rendering(): Rendering
    {
        return $this->container->get(Rendering::class);
    }

    // ------------------------------------------------------------------
    // component element / slots

    /**
     * Render `<x-name ...>`: resolve the element definition, split tag
     * attributes into bindable props vs host attributes, and hand off to
     * Rendering::renderComponent — the same entry point the DOM path
     * uses, so the component renders through whichever engine its own
     * view uses.
     *
     * @param array<string, mixed> $context
     * @param array<string, mixed> $attrs raw tag attrs (':'-prefixed are bound)
     * @param array<string, string> $slots rendered slot contents
     */
    public function auElement(array $context, string $name, array $attrs = [], array $slots = []): string
    {
        $au = $this->au($context);
        $container = $au->container;
        $def = $container->get(ResourceResolver::class)->el($container, $name);

        if (!$def instanceof ElementComponentDefinition) {
            return $this->passthroughElement($name, $attrs, $slots);
        }

        [$props, $hostAttrs] = $this->splitAttrs($def, $attrs);
        return $this->rendering()->renderComponent(
            $au->controller,
            $def,
            $props,
            $hostAttrs,
            array_map(strval(...), $slots),
        );
    }

    /**
     * Plain elements that are not registered components pass through.
     *
     * @param array<string, mixed> $attrs
     * @param array<string, string> $slots
     */
    private function passthroughElement(string $name, array $attrs, array $slots): string
    {
        $html = '<' . $name;
        foreach ($attrs as $attrName => $value) {
            if ($value === false || $value === null) {
                continue;
            }
            $attr = ltrim((string) $attrName, ':');
            if ($value === true) {
                $html .= ' ' . $attr;
            } else {
                $html .= ' ' . $attr . '="' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            }
        }
        return $html . '>' . ($slots['default'] ?? '') . '</' . $name . '>';
    }

    /**
     * Split `<x-name>` attributes into component props and host
     * attributes.
     *
     * Class components: an attr maps to a prop when its (kebab) name is
     * a declared bindable, whether written plain or `:`-bound; every
     * other attr renders on the detached host.
     *
     * Template-only elements: every attr is a context variable
     * (kebab → camel) except class, id, style, data-* and aria-*
     * attributes which stay on the host.
     *
     * @param array<string, mixed> $attrs
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function splitAttrs(ElementComponentDefinition $def, array $attrs): array
    {
        $props = [];
        $host = [];
        $templateOnly = $def->type === HtmlOnlyElement::class || $def->type === null;

        $attrToProp = [];
        foreach ($def->bindables as $prop => $bd) {
            $attrToProp[$bd->attribute] = $prop;
        }

        foreach ($attrs as $attrName => $value) {
            $bound = str_starts_with((string) $attrName, ':');
            $attr = $bound ? substr((string) $attrName, 1) : (string) $attrName;
            if ($templateOnly) {
                if ($this->isHostAttr($attr)) {
                    $host[$attr] = $value;
                } else {
                    $props[camelCase($attr)] = $value;
                }
                continue;
            }
            if (isset($attrToProp[$attr])) {
                $props[$attrToProp[$attr]] = $value;
            } else {
                $host[$attr] = $value;
            }
        }
        return [$props, $host];
    }

    private function isHostAttr(string $attr): bool
    {
        return isset(self::HOST_ATTRS[$attr])
            || str_starts_with($attr, 'data-')
            || str_starts_with($attr, 'aria-');
    }

    // ------------------------------------------------------------------
    // slot outlets

    /** @param array<string, mixed> $context */
    public function auSlot(array $context, string $name, string|\Stringable $fallback = ''): \Stringable|string
    {
        $slot = $this->au($context)->slots[$name] ?? null;
        if ($slot === null || trim((string) $slot) === '') {
            return $fallback;
        }
        return $slot;
    }

    /** @param array<string, mixed> $context */
    public function slot(array $context, string $name = 'default'): \Stringable|string
    {
        return $this->au($context)->slots[$name] ?? '';
    }

    /** @param array<string, mixed> $context */
    public function hasSlot(array $context, string $name = 'default'): bool
    {
        $slot = $this->au($context)->slots[$name] ?? null;
        return $slot !== null && trim((string) $slot) !== '';
    }

    // ------------------------------------------------------------------
    // router helpers

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $attrs
     */
    public function auViewport(array $context, array $attrs = []): string
    {
        $name = (string) ($attrs['name'] ?? 'default');
        return $this->viewport($context, $name, [
            'default' => $attrs['default'] ?? '',
            'fallback' => $attrs['fallback'] ?? '',
            'usedBy' => $attrs['used-by'] ?? '',
        ]);
    }

    /**
     * @param array<string, mixed> $context
     * @param array{default?: mixed, fallback?: mixed, usedBy?: string} $options
     */
    public function viewport(array $context, string $name = 'default', array $options = []): string
    {
        $au = $this->au($context);
        $container = $au->container;
        if (!class_exists(Router::class) || !$container->has(Router::class, true)) {
            return '';
        }
        $ctx = $container->has(RouteContext::class, true) ? $container->get(RouteContext::class) : null;
        if (!$ctx instanceof RouteContext) {
            throw TwigException::create(TwigError::ViewportOutsideRoute);
        }
        $router = $container->get(Router::class);
        $default = $options['default'] ?? '';
        $fallback = $options['fallback'] ?? '';
        $usedBy = (string) ($options['usedBy'] ?? '');

        $resolution = $router->resolveViewport(
            $ctx,
            $name,
            $usedBy,
            is_string($default) ? $default : '',
            $fallback === '' ? '' : $fallback,
        );
        if ($resolution === null) {
            return '';
        }
        $inner = $this->rendering()->renderComponent(
            $au->controller,
            $resolution->definition,
            [],
            [],
            [],
            $resolution->container,
            $resolution->beforeBind,
            null,
            $resolution->prepared,
            wrapHost: false,
        );
        $tag = '<au-viewport' . ($name === 'default' ? '' : ' name="' . htmlspecialchars($name, ENT_QUOTES) . '"') . '>';
        return $tag . $inner . '</au-viewport>';
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $params
     */
    public function path(array $context, string $route, array $params = []): ?string
    {
        $container = $this->au($context)->container;
        if (!$container->has(Router::class, true)) {
            return null;
        }
        $router = $container->get(Router::class);
        $ctx = $container->has(RouteContext::class, true) ? $container->get(RouteContext::class) : null;
        $instruction = $this->instruction($route, $params);
        try {
            return $router->generateUrl($instruction, $ctx, $router->basePath());
        } catch (\Aurelia\Router\RedirectException|\Aurelia\Router\NavigationDeniedException $e) {
            throw $e;
        } catch (\Aurelia\Router\RouterException) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $params
     */
    public function isActive(array $context, string $route, array $params = []): bool
    {
        $container = $this->au($context)->container;
        if (!$container->has(Router::class, true)) {
            return false;
        }
        $ctx = $container->has(RouteContext::class, true) ? $container->get(RouteContext::class) : null;
        $instruction = $this->instruction($route, $params);
        try {
            return $container->get(Router::class)->isActive($instruction, $ctx);
        } catch (\Aurelia\Router\RedirectException|\Aurelia\Router\NavigationDeniedException $e) {
            throw $e;
        } catch (\Aurelia\Router\RouterException) {
            return false;
        }
    }

    /**
     * Route instructions: absolute/relative paths pass through as
     * strings; anything else (route ids like 'user-detail', plain paths
     * like 'users/3') resolves through the route pipeline.
     *
     * @param array<string, mixed> $params
     */
    private function instruction(string $route, array $params): mixed
    {
        if (str_starts_with($route, '/') || str_starts_with($route, './') || str_starts_with($route, '../')) {
            if ($params !== []) {
                // path routes still carry params — as the query string,
                // inserted before any #fragment
                [$path, $fragment] = array_pad(explode('#', $route, 2), 2, '');
                $route = $path . (str_contains($path, '?') ? '&' : '?') . http_build_query($params)
                    . ($fragment === '' ? '' : '#' . $fragment);
            }
            return $route;
        }
        return ViewportInstruction::create(['component' => $route, 'params' => $params !== [] ? $params : null]);
    }

    // ------------------------------------------------------------------
    // au-compose

    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $attrs
     */
    public function auCompose(array $context, array $attrs = []): string
    {
        $au = $this->au($context);
        $container = $au->container;
        $component = $attrs['component'] ?? $attrs[':component'] ?? null;
        $model = $attrs['model'] ?? $attrs[':model'] ?? null;

        $viewModel = null;
        if ($component instanceof ElementComponentDefinition) {
            $def = $component;
        } elseif (is_object($component)) {
            $viewModel = $component;
            $def = Definitions::elementDefinition($component::class);
        } elseif (is_string($component) && $component !== '') {
            $def = null;
            if (class_exists($component)) {
                $def = Definitions::elementDefinition($component);
            }
            if ($def === null) {
                $def = $container->get(ResourceResolver::class)->el($container, $component);
            }
            if (!$def instanceof ElementComponentDefinition) {
                throw TwigException::create(TwigError::InvalidComposeComponent, var_export($component, true));
            }
        } else {
            throw TwigException::create(TwigError::InvalidComposeComponent, get_debug_type($component));
        }

        $beforeBind = null;
        if ($model !== null && $viewModel !== null && method_exists($viewModel, 'activate')) {
            $beforeBind = static function (Controller $child) use ($model, $viewModel): void {
                $viewModel->activate($model);
            };
        } elseif ($model !== null && $viewModel === null) {
            $beforeBind = static function (Controller $child) use ($model): void {
                $vm = $child->viewModel;
                if ($vm !== null && method_exists($vm, 'activate')) {
                    $vm->activate($model);
                }
            };
        }
        return $this->rendering()->renderComponent(
            $au->controller,
            $def,
            [],
            [],
            [],
            null,
            $beforeBind,
            $viewModel,
        );
    }

    // ------------------------------------------------------------------
    // validation + state helpers

    /**
     * errors() → ValidationErrors list; errors(object) / errors(object,
     * property) filter by target and property; errors('property') is a
     * property-only filter — mirroring validation-controller
     * resultObjects matching (object identity; property name).
     *
     * @param array<string, mixed> $context
     * @return list<string>
     */
    public function errors(array $context, object|string|null $objectOrProperty = null, ?string $property = null): array
    {
        $object = null;
        if (is_string($objectOrProperty)) {
            if ($property === null) {
                $property = $objectOrProperty;
            }
        } else {
            $object = $objectOrProperty;
        }
        $container = $this->au($context)->container;
        $class = \Aurelia\ValidationHtml\ValidationController::class;
        if (!$container->has($class, true)) {
            return [];
        }
        /** @var \Aurelia\ValidationHtml\ValidationController $vc */
        $vc = $container->get($class);
        $out = [];
        foreach ($vc->results as $result) {
            if ($object !== null && $result->object !== $object) {
                continue;
            }
            if ($property !== null && $result->propertyName !== $property) {
                continue;
            }
            if (!$result->valid && is_string($result->message)) {
                $out[] = $result->message;
            }
        }
        return $out;
    }

    /**
     * state() → the default store's state; state(store) → a Store
     * instance's state; state('name') → a named store's state.
     */
    /** @param array<string, mixed> $context */
    public function state(array $context, mixed $store = null): mixed
    {
        $container = $this->au($context)->container;
        if ($store instanceof \Aurelia\State\Store) {
            return $store->getState();
        }
        if (is_string($store) && $store !== ''
            && $container->has(\Aurelia\State\StoreRegistry::class, true)) {
            /** @var \Aurelia\State\StoreRegistry $registry */
            $registry = $container->get(\Aurelia\State\StoreRegistry::class);
            return $registry->hasStore($store) ? $registry->getStore($store)->getState() : null;
        }
        if (!$container->has(\Aurelia\State\Store::class, true)) {
            return null;
        }
        /** @var \Aurelia\State\Store $store */
        $store = $container->get(\Aurelia\State\Store::class);
        return $store->getState();
    }
}
