<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\Kernel\Container;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Binding\Binding;
use Aurelia\RuntimeHtml\Dom\RenderLocation;
use Aurelia\TemplateCompiler\BindablesInfo;
use Aurelia\TemplateCompiler\ComponentDefinition;
use Aurelia\TemplateCompiler\Instruction\Instruction;

/**
 * The unified controller for custom elements, custom attributes and
 * synthetic views — a server-side, synchronous simplification of
 * aurelia-core's Controller.
 *
 * Lifecycle (all sync): construction (DI) -> bindables assigned -> define
 * -> hydrating -> hydrated -> created -> binding -> bound -> attaching ->
 * attached. After serialization: detaching -> unbinding -> dispose.
 */
final class Controller
{
    public VmKind $kind;
    public ?object $viewModel = null;
    public ?ComponentDefinition $definition = null;
    public ?Scope $scope = null;
    public Container $container;
    public ?Controller $parent = null;
    public ?Controller $initiator = null;

    /** @var list<Binding> */
    public array $bindings = [];

    /** @var list<Controller> */
    public array $children = [];

    /**
     * @var list<Controller> child controllers created while hydrating this
     *      controller's row (in instruction order)
     */
    public array $rowChildren = [];

    public ?\Dom\Node $host = null;
    public ?RenderLocation $location = null;

    /**
     * The view this controller owns (elements + synthetic views).
     *
     * @var View|null
     */
    public ?View $view = null;

    public ?HydrationContext $hydrationContext = null;

    /**
     * Bindable prop bindings the parent created against this controller's
     * view model — used for from-view/two-way write-back at `bound`.
     *
     * @var list<Binding>
     */
    public array $bindableBindings = [];

    /** @var list<\Aurelia\TemplateCompiler\AttrSyntax>|null captured attrs for `...$attrs` transfer */
    public ?array $capturedAttrs = null;

    /** @var list<object> resolved #[LifecycleHooks] instances for this controller */
    public array $lifecycleHooks = [];

    public bool $isBound = false;
    public bool $isActive = false;
    public bool $isBoundDone = false;

    /** @internal */
    public ?RenderSession $session = null;

    /**
     * Slot HTML provided for an engine-rendered element (slot name =>
     * rendered markup), handed to the view engine at the render step.
     * @internal
     * @var array<string, string>
     */
    public array $engineSlots = [];

    /**
     * The engine output captured during `activate` — `renderComponent`
     * reads it to build the host tag.
     * @internal
     */
    public ?string $engineOutput = null;

    public string $name = '';

    public function __construct(VmKind $kind, Container $container)
    {
        $this->kind = $kind;
        $this->container = $container;
    }

    /**
     * Look up the bindable declared for a property target on this
     * controller's view model.
     */
    public function targetBindable(mixed $target, string $prop): ?\Aurelia\TemplateCompiler\BindableDefinition
    {
        if ($target !== $this->viewModel || $this->definition === null) {
            return null;
        }
        return $this->definition->bindables[$prop] ?? null;
    }

    public function attrMapper(): ?Dom\AttrMapper
    {
        $config = $this->container->get(RuntimeConfiguration::class);
        return $config->attrMapper();
    }

    public function bindablesInfo(): ?BindablesInfo
    {
        $def = $this->definition;
        if ($def === null) {
            return null;
        }
        return $this->container->get(ResourceResolver::class)->bindables($def);
    }

    /**
     * Instruction rows of descendant targets inside this controller's host
     * element, within the same (owning) template. This is the documented
     * descendant-instructions API: a custom attribute can enumerate the
     * compiled instructions of the elements nested in its host — e.g. to
     * discover `& validate`-style bindings among descendant `.bind`s.
     *
     * @return list<array{0: \Dom\Node|Dom\RenderLocation, 1: list<Instruction>}>
     */
    public function descendantInstructionRows(): array
    {
        $host = $this->host;
        $view = $this->view ?? $this->parent?->view;
        if ($host === null || $view === null) {
            return [];
        }
        $out = [];
        foreach ($view->targetRows as [$target, $row]) {
            $node = $target;
            // resolve through render locations: a location inside the host counts
            $probe = $node instanceof Dom\RenderLocation ? $node->start : $node;
            if ($probe === $host) {
                continue;
            }
            $p = $probe;
            while ($p !== null) {
                if ($p === $host) {
                    $out[] = [$node, $row];
                    break;
                }
                $p = $p->parentNode;
            }
        }
        return $out;
    }

    /**
     * All PropertyBinding-style instructions (prop name => to) under the
     * host element — convenience over descendantInstructionRows().
     *
     * @return list<string>
     */
    public function descendantBoundPropertyNames(): array
    {
        $names = [];
        foreach ($this->descendantInstructionRows() as [, $row]) {
            foreach ($row as $instruction) {
                if ($instruction instanceof \Aurelia\TemplateCompiler\Instruction\PropertyBindingInstruction) {
                    $names[] = $instruction->to;
                }
            }
        }
        return $names;
    }

    public function addBinding(Binding $binding): void
    {
        $this->bindings[] = $binding;
    }

    public function addChild(Controller $controller): void
    {
        $this->children[] = $controller;
        $this->rowChildren[] = $controller;
    }

    public function getRefTarget(string $refTargetName, \Dom\Node $refHost, RenderSession $session): object
    {
        if ($refTargetName === 'element') {
            if (!$refHost instanceof \Dom\Element) {
                throw RuntimeHtmlException::create(RuntimeHtmlError::RefNotFound, 'element');
            }
            return $refHost;
        }
        $controllers = $session->controllersFor($refHost);
        switch ($refTargetName) {
            case 'controller':
                foreach ($controllers as $c) {
                    if ($c->kind === VmKind::CustomElement) {
                        return $c;
                    }
                }
                throw RuntimeHtmlException::create(RuntimeHtmlError::RefNotFound, 'controller');
            case 'view':
                throw RuntimeHtmlException::create(RuntimeHtmlError::NotSupportedViewRef);
            case 'component':
            case 'view-model':
                foreach ($controllers as $c) {
                    if ($c->kind === VmKind::CustomElement) {
                        return $c->viewModel ?? $c;
                    }
                }
                throw RuntimeHtmlException::create(RuntimeHtmlError::RefNotFound, 'component');
            default:
                foreach ($controllers as $c) {
                    if ($c->kind === VmKind::CustomAttribute && $c->definition !== null && (
                        $c->definition->name === $refTargetName
                        || in_array($refTargetName, $c->definition->aliases, true)
                    )) {
                        return $c->viewModel ?? $c;
                    }
                }
                foreach ($controllers as $c) {
                    if ($c->kind === VmKind::CustomElement && $c->definition !== null && (
                        $c->definition->name === $refTargetName
                        || in_array($refTargetName, $c->definition->aliases, true)
                    )) {
                        return $c->viewModel ?? $c;
                    }
                }
                throw RuntimeHtmlException::create(RuntimeHtmlError::RefNotFound, $refTargetName);
        }
    }
}
