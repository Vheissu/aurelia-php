<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\Kernel\Container;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * What a resolved `<au-viewport>` should render — produced by
 * `Router::resolveViewport`, consumed by `AuViewportElement` (DOM path)
 * and Twig's `viewport()` (string path).
 */
final class ViewportResolution
{
    /**
     * @param (callable(Controller): void)|null $beforeBind router canLoad/loading hooks
     */
    public function __construct(
        public readonly ElementComponentDefinition $definition,
        public readonly Container $container,
        public readonly mixed $beforeBind,
        public readonly ?Controller $prepared = null,
    ) {
    }
}
