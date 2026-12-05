<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Aurelia\Kernel\Container;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\Request;
use Aurelia\RuntimeHtml\ViewEngineInterface;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Twig\Environment;

/**
 * Renders element definitions whose `viewEngine` is 'twig'.
 *
 * Context: every initialized public property of the view model becomes a
 * top-level variable, plus `this` (the view model), `request` (the
 * request-scoped `Request`, null outside `handle()`) and `_au` (the
 * `AuContext` carrying slots + controller + container). Public methods
 * are not variables but remain reachable via `this`.
 */
final class TwigViewEngine implements ViewEngineInterface
{
    public function __construct(
        private readonly Container $container,
    ) {
    }

    public function render(Controller $controller, array $slots): string
    {
        $env = $this->container->get(Environment::class);
        $vm = $controller->viewModel;
        $container = $controller->container ?? $this->container;

        $context = $vm === null ? [] : get_object_vars($vm);
        $context['this'] = $vm;
        $context['request'] = $container->has(Request::class, true) ? $container->get(Request::class) : null;
        // slot contents are rendered HTML — Markup keeps them safe
        // under autoescape when read through `_au.slots`
        $safe = array_map(
            static fn (string $s): \Twig\Markup => new \Twig\Markup($s, 'UTF-8'),
            $slots,
        );
        $context['_au'] = new AuContext($controller, $safe, $container);

        $name = $this->templateName($controller, $env);
        try {
            return $env->render($name, $context);
        } catch (\Twig\Error\Error $e) {
            // router control flow (redirectTo / canLoad(false) / unknown
            // route) may be raised by helpers inside the template — it
            // must reach Aurelia::handle unwrapped
            $cause = $e->getPrevious();
            while ($cause instanceof \Twig\Error\Error && $cause->getPrevious() !== null) {
                $cause = $cause->getPrevious();
            }
            if ($cause instanceof \Aurelia\Router\RouterException) {
                throw $cause;
            }
            throw $e;
        }
    }

    private function templateName(Controller $controller, Environment $env): string
    {
        $def = $controller->definition;
        $loader = $env->getLoader();
        if ($def instanceof ElementComponentDefinition && $def->templateFile !== null) {
            if ($loader instanceof AureliaLoader) {
                // component views are discovered files — allow them
                // explicitly so absolute names can't load anything else
                $loader->allowFile($def->templateFile);
            }
            return $def->templateFile;
        }
        if ($def instanceof ElementComponentDefinition && is_string($def->template)) {
            if ($loader instanceof AureliaLoader) {
                return $loader->addInline($def->template);
            }
            throw TwigException::create(TwigError::InlineTemplateUnavailable);
        }
        throw TwigException::create(TwigError::InlineTemplateUnavailable);
    }
}
