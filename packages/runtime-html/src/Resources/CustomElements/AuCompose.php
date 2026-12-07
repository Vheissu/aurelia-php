<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\CustomElements;

use Aurelia\Kernel\Container;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\RuntimeHtmlError;
use Aurelia\RuntimeHtml\RuntimeHtmlException;
use Aurelia\RuntimeHtml\ViewFactory;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * `<au-compose>` — renders a component or template string into its
 * location. `component` accepts a class-string, an instance, a definition,
 * or null (template-only). `template` accepts markup. `model` is passed to
 * the component's `activate($model)` before binding; `scopeBehavior`
 * ("auto"|"scoped") controls whether the composed view binds in the
 * component's own scope.
 */
#[CustomElement(name: 'au-compose', containerless: true, bindables: ['component', 'template', 'model', 'scopeBehavior'])]
final class AuCompose
{
    public mixed $component = null;
    public mixed $template = null;
    public mixed $model = null;
    public string $scopeBehavior = 'auto';

    /** @internal */
    /** @phpstan-ignore property.onlyWritten */
    private ?Controller $view = null;

    public function __construct(
        private readonly \Aurelia\RuntimeHtml\Dom\RenderLocation $location,
        private readonly Container $container,
        private readonly Controller $controller,
        private readonly \Aurelia\RuntimeHtml\Rendering $rendering,
    ) {
    }

    public function binding(Controller $initiator, ?Controller $parent): void
    {
        $scope = $initiator->scope;
        $session = $initiator->session;
        if ($scope === null || $session === null) {
            return;
        }
        if ($this->scopeBehavior !== 'auto' && $this->scopeBehavior !== 'scoped') {
            throw RuntimeHtmlException::create(RuntimeHtmlError::InvalidScopeBehavior, $this->scopeBehavior);
        }

        $component = $this->resolveComponent();
        $template = $this->template !== null ? $this->template : $component['def']?->template;

        $viewScope = $scope;
        if ($component['vm'] !== null && $this->scopeBehavior === 'auto') {
            $viewScope = Scope::create($component['vm']);
        }

        $def = $this->template === null && $component['def'] !== null && $component['def']->template !== null
            ? $component['def']
            : new ElementComponentDefinition(
                name: 'au-compose-anonymous',
                template: $template,
                needsCompile: true,
            );
        if ($component['vm'] !== null) {
            // activate($model) before binding, per spec
            $vm = $component['vm'];
            if (is_object($vm) && method_exists($vm, 'activate')) {
                $vm->activate($this->model);
            }
        }

        $this->view = $this->rendering->activateComposedView(
            $def,
            is_object($component['vm']) ? $component['vm'] : null,
            $component['def'] !== null && $component['container'] !== null ? $component['container'] : $this->container,
            $this->controller,
            $viewScope,
            $this->location,
            $session,
        );
    }

    /**
     * @return array{vm: ?object, def: ?ElementComponentDefinition, container: ?Container}
     */
    private function resolveComponent(): array
    {
        $c = $this->component;
        if ($c === null) {
            return ['vm' => null, 'def' => null, 'container' => null];
        }
        if ($c instanceof ElementComponentDefinition) {
            $vm = $c->type !== null && class_exists($c->type)
                ? $this->container->invoke($c->type)
                : null;
            return ['vm' => $vm, 'def' => $c, 'container' => $this->container];
        }
        if (is_string($c) && class_exists($c)) {
            $def = \Aurelia\RuntimeHtml\Definitions::elementDefinition($c);
            return ['vm' => $this->container->invoke($c), 'def' => $def, 'container' => $this->container];
        }
        if (is_string($c)) {
            // resource name lookup
            $def = $this->controller->container->get(\Aurelia\RuntimeHtml\ResourceResolver::class)->el($this->container, $c);
            if ($def !== null) {
                $vm = $def->type !== null && class_exists($def->type)
                    ? $this->container->invoke($def->type)
                    : new \stdClass();
                return ['vm' => $vm, 'def' => $def, 'container' => $this->container];
            }
            return ['vm' => null, 'def' => null, 'container' => null];
        }
        if (is_object($c)) {
            $def = \Aurelia\RuntimeHtml\Definitions::elementDefinition($c::class);
            return ['vm' => $c, 'def' => $def, 'container' => $this->container];
        }
        return ['vm' => null, 'def' => null, 'container' => null];
    }
}
