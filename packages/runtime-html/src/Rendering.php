<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\ExpressionParser\Ast\ForOfStatement;
use Aurelia\Kernel\Container;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Binding\AttributeBinding;
use Aurelia\RuntimeHtml\Binding\Binding;
use Aurelia\RuntimeHtml\Binding\ContentBinding;
use Aurelia\RuntimeHtml\Binding\InterpolationBinding;
use Aurelia\RuntimeHtml\Binding\LetBinding;
use Aurelia\RuntimeHtml\Binding\ListenerBinding;
use Aurelia\RuntimeHtml\Binding\PropertyBinding;
use Aurelia\RuntimeHtml\Binding\RefBinding;
use Aurelia\RuntimeHtml\Binding\SpreadTransferedBinding;
use Aurelia\RuntimeHtml\Binding\SpreadValueBinding;
use Aurelia\RuntimeHtml\Dom\DomWriter;
use Aurelia\RuntimeHtml\Dom\RenderLocation;
use Aurelia\TemplateCompiler\AttributeComponentDefinition;
use Aurelia\TemplateCompiler\BindingMode;
use Aurelia\TemplateCompiler\ComponentDefinition;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Aurelia\TemplateCompiler\Instruction\AttributeBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\HydrateAttributeInstruction;
use Aurelia\TemplateCompiler\Instruction\HydrateElementInstruction;
use Aurelia\TemplateCompiler\Instruction\HydrateLetElementInstruction;
use Aurelia\TemplateCompiler\Instruction\HydrateTemplateControllerInstruction;
use Aurelia\TemplateCompiler\Instruction\Instruction;
use Aurelia\TemplateCompiler\Instruction\InterpolationInstruction;
use Aurelia\TemplateCompiler\Instruction\IteratorBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\LetBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\ListenerBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\PropertyBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\RefBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\SetAttributeInstruction;
use Aurelia\TemplateCompiler\Instruction\SetClassAttributeInstruction;
use Aurelia\TemplateCompiler\Instruction\SetPropertyInstruction;
use Aurelia\TemplateCompiler\Instruction\SetStyleAttributeInstruction;
use Aurelia\TemplateCompiler\Instruction\SpreadElementPropBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\SpreadTransferedBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\SpreadValueBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\StylePropertyBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\TextBindingInstruction;
use Aurelia\TemplateCompiler\InstructionType;
use function Aurelia\Kernel\camelCase;

/**
 * The instruction walker: instantiates compiled definitions into DOM
 * views, creates controllers + bindings, and drives the synchronous
 * lifecycle. Server-side equivalent of aurelia-core's renderer +
 * controller._hydrate/_activate.
 */
final class Rendering
{
    public function __construct(
        private readonly RuntimeConfiguration $config,
        private readonly ResourceResolver $resources,
        private readonly LifecycleHooksRegistry $hooks,
    ) {
    }

    /**
     * Render the application root component into $host.
     *
     * @param class-string|object $component
     * @param array<string, mixed> $bindables
     */
    public function renderRoot(
        ElementComponentDefinition $definition,
        object|string $component,
        array $bindables,
        \Dom\Node $host,
        Container $container,
    ): Controller {
        $session = new RenderSession();
        // the render root: the document for attached hosts, the owning
        // fragment for detached (fixture) hosts — portals query into it
        $session->rootNode = $host->getRootNode();
        $container = $this->resources->registerDependencies($container, $definition);
        if ($definition->needsCompile) {
            $definition = $this->compileDefinition($definition, $container);
        }

        $ctrl = new Controller(VmKind::CustomElement, $container);
        $ctrl->definition = $definition;
        $ctrl->session = $session;
        $ctrl->host = $host;
        $ctrl->name = $definition->name;
        $ctrl->hydrationContext = new HydrationContext($ctrl, null, null, null, $definition);
        $ctrl->lifecycleHooks = $this->hooks->createFor($container);
        if ($ctrl->viewModel === null) {
            $ctrl->viewModel = is_string($component)
                ? ($component === HtmlOnlyElement::class ? new HtmlOnlyElement() : $container->invoke($component))
                : $component;
        }
        $isEngine = $definition->viewEngine !== null;
        if ($isEngine) {
            $this->viewEngineFor($container, $definition);
        } else {
            $view = $this->instantiateView($definition, $session);
            $view->session = $session;
            $ctrl->view = $view;
        }
        $session->attach($ctrl, $host);
        if (!$isEngine) {
            $this->attachViewNodes($view, $host, $definition);
        }

        $vm = $ctrl->viewModel;
        $this->callHooks($ctrl, 'hydrating', [$ctrl]);
        $this->callHooks($ctrl, 'hydrated', [$ctrl]);
        $this->callHooks($ctrl, 'created', [$ctrl]);

        $ctrl->scope = Scope::create($vm);
        // set any root bindables literally
        foreach ($bindables as $prop => $value) {
            $bindable = $definition->bindables[$prop] ?? null;
            if ($bindable !== null) {
                $vm->{$bindable->name} = $bindable->coerce($value);
            } else {
                $vm->{$prop} = $value;
            }
        }

        $this->callHooks($ctrl, 'binding', [$ctrl, null]);
        $ctrl->isBound = true;
        if ($ctrl->scope !== null && $ctrl->view !== null) {
            $this->activateViewRows($ctrl, $ctrl->view, $ctrl->scope, $session);
        }
        $this->callHooks($ctrl, 'bound', [$ctrl, null]);
        $this->callHooks($ctrl, 'attaching', [$ctrl, null]);
        $ctrl->isActive = true;
        if ($isEngine) {
            $this->renderEngineView($ctrl);
        }
        $this->callHooks($ctrl, 'attached', [$ctrl]);

        $this->flushPending($session);
        return $ctrl;
    }

    /**
     * Flush phase, after the whole tree has reached `attached`: deferred
     * leaf bindings evaluate once in target order (so hook-mutated state
     * is reflected), then select reconciliation, shadow DOM wrappers and
     * portals run against the final tree.
     */
    public function flushPending(RenderSession $session): void
    {
        foreach ($session->pendingBindings as $binding) {
            $binding->flush();
        }
        $session->pendingBindings = [];
        foreach ($session->pendingCallbacks as $callback) {
            $callback();
        }
        $session->pendingCallbacks = [];
        $session->flushDone = true;
        foreach ($session->pendingSelects as [$select, $value]) {
            DomWriter::flushSelectWithSession($session, $select, $value);
        }
        $session->pendingSelects = [];
        foreach ($session->pendingShadows as [$nodes, $template]) {
            $markup = '';
            OutputNormalizer::clean($nodes);
            foreach ($nodes->childNodes as $child) {
                $markup .= $nodes->ownerDocument instanceof \Dom\HTMLDocument
                    ? $nodes->ownerDocument->saveHtml($child)
                    : '';
            }
            $template->innerHTML = $markup;
        }
        $session->pendingShadows = [];
        $this->flushPortals($session);
    }

    /**
     * Relocate portal views to their target element in the final document.
     */
    private function flushPortals(RenderSession $session): void
    {
        $root = $session->rootNode;
        foreach ($session->pendingPortals as [$view, $selector, $position, $strict]) {
            $target = $root !== null && method_exists($root, 'querySelector')
                ? $root->querySelector($selector)
                : null;
            if ($target === null) {
                if ($strict) {
                    throw RuntimeHtmlException::create(RuntimeHtmlError::PortalTargetNotFound, $selector);
                }
                continue; // render in place
            }
            // move all nodes between the view's location markers
            $location = $view->location;
            if ($location === null) {
                continue;
            }
            $nodes = [];
            $n = $location->start->nextSibling;
            while ($n !== null && $n !== $location->end) {
                $next = $n->nextSibling;
                $nodes[] = $n;
                $n = $next;
            }
            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
            switch ($position) {
                case 'afterbegin':
                    $ref = $target->firstChild;
                    foreach ($nodes as $node) {
                        $target->insertBefore($node, $ref);
                    }
                    break;
                case 'beforebegin':
                    foreach ($nodes as $node) {
                        $target->parentNode?->insertBefore($node, $target);
                    }
                    break;
                case 'afterend':
                    $ref = $target->nextSibling;
                    foreach ($nodes as $node) {
                        $target->parentNode?->insertBefore($node, $ref);
                    }
                    break;
                case 'beforeend':
                default:
                    foreach ($nodes as $node) {
                        $target->appendChild($node);
                    }
            }
        }
        $session->pendingPortals = [];
    }

    /**
     * Clone a compiled template and pair its `<!--au-->` markers with the
     * definition's instruction rows.
     */
    public function instantiateView(ElementComponentDefinition $definition, ?RenderSession $session = null): View
    {
        /** @var \Dom\DocumentFragment|\Dom\Element $template */
        $template = $definition->template;
        /** @var \Dom\Node $clone */
        $clone = $template->cloneNode(true);
        // import into the session's document when the compiled template
        // came from a different owner (factory/cache document)
        $doc = $session?->document();
        if ($doc !== null && $clone->ownerDocument !== $doc) {
            $clone = $doc->importNode($clone, true);
        }
        $rows = $definition->instructions;
        $targetRows = [];
        $rowIndex = 0;
        foreach (self::markersInDocumentOrder($clone) as $marker) {
            $target = RenderLocation::forMarker($marker);
            if ($target === null) {
                $next = $marker->nextSibling;
                if ($next === null) {
                    throw RuntimeHtmlException::create(RuntimeHtmlError::InvalidTemplate, 'marker without target');
                }
                $target = $next;
            }
            $targetRows[] = [$target, $rows[$rowIndex] ?? []];
            ++$rowIndex;
        }
        return new View($clone, $targetRows);
    }

    /**
     * @return list<\Dom\Comment>
     */
    private static function markersInDocumentOrder(\Dom\Node $root): array
    {
        $out = [];
        $walker = [$root];
        while ($walker !== []) {
            $node = array_shift($walker);
            if ($node instanceof \Dom\Comment && $node->textContent === 'au') {
                $out[] = $node;
            }
            // push children in order
            $children = [];
            for ($child = $node->firstChild; $child !== null; $child = $child->nextSibling) {
                $children[] = $child;
            }
            array_splice($walker, 0, 0, $children);
        }
        return $out;
    }

    /**
     * Process a view's rows. Two phases mirroring aurelia-core:
     *  1. apply every row's instructions — creating bindings and child
     *     controllers (so `else`-style linking can see all siblings);
     *  2. per row, in document order: bind the row's bindings then
     *     activate the row's children — so a child's `bound` write-back
     *     precedes evaluation of later targets in the same template.
     */
    public function activateViewRows(Controller $ctrl, View $view, Scope $scope, RenderSession $session): void
    {
        $this->hydrateViewRows($ctrl, $view, $session);
        $this->bindAndAttachViewRows($ctrl, $view, $scope, $session);
    }

    /**
     * Apply every row's instructions — creating bindings and child
     * controllers (so `else`-style linking can see all siblings).
     */
    public function hydrateViewRows(Controller $ctrl, View $view, RenderSession $session): void
    {
        $view->session = $session;
        $view->rowSpans = [];
        foreach ($view->targetRows as [$target, $row]) {
            $bindingsBefore = count($ctrl->bindings);
            $childrenBefore = count($ctrl->rowChildren);
            foreach ($row as $instruction) {
                $this->applyInstruction($ctrl, $instruction, $target, $session);
            }
            $view->rowSpans[] = [$bindingsBefore, count($ctrl->bindings), $childrenBefore, count($ctrl->rowChildren)];
        }
    }

    /**
     * Per row, in document order: bind the row's bindings then activate
     * the row's children — so a child's `bound` write-back precedes
     * evaluation of later targets in the same template.
     */
    public function bindAndAttachViewRows(Controller $ctrl, View $view, Scope $scope, RenderSession $session): void
    {
        $view->session = $session;
        foreach ($view->rowSpans as [$bStart, $bEnd, $cStart, $cEnd]) {
            for ($i = $bStart; $i < $bEnd; ++$i) {
                $ctrl->bindings[$i]->bind($scope);
            }
            for ($i = $cStart; $i < $cEnd; ++$i) {
                $this->activate($ctrl->rowChildren[$i], $scope, $session);
            }
        }
        $view->rowSpans = [];
    }

    /**
     * Create and activate a synthetic view inside a render location.
     */
    public function activateSyntheticView(
        ElementComponentDefinition $definition,
        Controller $parent,
        Scope $scope,
        RenderLocation $location,
        RenderSession $session,
    ): Controller {
        if ($definition->needsCompile) {
            $definition = $this->compileDefinition($definition, $parent->container);
        }
        $ctrl = new Controller(VmKind::SyntheticView, $parent->container);
        $ctrl->definition = $definition;
        $ctrl->parent = $parent;
        $ctrl->session = $session;
        $ctrl->location = $location;
        $ctrl->name = $definition->name;
        $ctrl->scope = $scope;
        $parent->addChild($ctrl);

        $view = $this->instantiateView($definition, $session);
        $view->session = $session;
        $ctrl->view = $view;
        $location->insert($view->nodes);

        $ctrl->isBound = true;
        $this->activateViewRows($ctrl, $view, $scope, $session);
        $ctrl->isBoundDone = true;
        $ctrl->isActive = true;
        return $ctrl;
    }

    /**
     * Hydrate-only synthetic view: instantiate + insert + row instruction
     * application, but no binding/activation. Used by `switch`/`promise`
     * template controllers, which must hydrate their inner controllers at
     * link time but activate the view later.
     */
    public function hydrateSyntheticView(
        ElementComponentDefinition $definition,
        Controller $parent,
        RenderLocation $location,
        RenderSession $session,
    ): Controller {
        if ($definition->needsCompile) {
            $definition = $this->compileDefinition($definition, $parent->container);
        }
        $ctrl = new Controller(VmKind::SyntheticView, $parent->container);
        $ctrl->definition = $definition;
        $ctrl->parent = $parent;
        $ctrl->session = $session;
        $ctrl->location = $location;
        $ctrl->name = $definition->name;
        $parent->addChild($ctrl);

        $view = $this->instantiateView($definition, $session);
        $view->session = $session;
        $ctrl->view = $view;
        $location->insert($view->nodes);
        $this->hydrateViewRows($ctrl, $view, $session);
        return $ctrl;
    }

    /**
     * Render a `<au-compose>` view: a compiled (or string-template)
     * definition into the compose location, owned by the compose
     * controller. $vm may be null (template-only compose).
     */
    public function activateComposedView(
        ElementComponentDefinition $definition,
        ?object $vm,
        Container $container,
        Controller $parent,
        Scope $scope,
        RenderLocation $location,
        RenderSession $session,
    ): Controller {
        $container = $this->resources->registerDependencies($container, $definition);
        if ($definition->needsCompile) {
            $definition = $this->compileDefinition($definition, $container);
        }
        $ctrl = new Controller(VmKind::SyntheticView, $container);
        $ctrl->definition = $definition;
        $ctrl->viewModel = $vm;
        $ctrl->parent = $parent;
        $ctrl->session = $session;
        $ctrl->location = $location;
        $ctrl->name = $definition->name;
        $ctrl->scope = $scope;
        $parent->addChild($ctrl);

        if ($definition->viewEngine !== null) {
            $this->viewEngineFor($container, $definition);
            $ctrl->view = null;
            // same lifecycle a hydrated component gets in activate()
            $this->callHooks($ctrl, 'binding', [$ctrl, $ctrl->parent]);
            $ctrl->isBound = true;
            $this->callHooks($ctrl, 'bound', [$ctrl, $ctrl->parent]);
            $ctrl->isBoundDone = true;
            $this->callHooks($ctrl, 'attaching', [$ctrl, $ctrl->parent]);
            $ctrl->isActive = true;
            $this->renderEngineView($ctrl);
            $this->callHooks($ctrl, 'attached', [$ctrl]);
            return $ctrl;
        }

        $view = $this->instantiateView($definition, $session);
        $view->session = $session;
        $ctrl->view = $view;
        $location->insert($view->nodes);

        $ctrl->isBound = true;
        $this->activateViewRows($ctrl, $view, $scope, $session);
        $ctrl->isBoundDone = true;
        $ctrl->isActive = true;
        return $ctrl;
    }

    /**
     * Create the controller and view model for a routed component ahead
     * of rendering, so `canLoad`/`loading` can run before the document
     * renders. Returns null when the view model's constructor asks for
     * a `\Dom\Element`/`\Dom\Node` — the host element only exists once
     * the viewport renders, so those components keep render-time
     * instantiation and hooks. No host, session or parent is set; the
     * render path fills those in on the returned controller.
     */
    public function prepareRoutedComponent(
        ElementComponentDefinition $definition,
        Container $nodeContainer,
    ): ?Controller {
        $type = $definition->type;
        if ($type !== null && $type !== HtmlOnlyElement::class && class_exists($type)
            && self::constructorInjectsDom($type)) {
            return null;
        }
        $nodeContainer = $this->resources->registerDependencies($nodeContainer, $definition);
        if ($definition->needsCompile) {
            $definition = $this->compileDefinition($definition, $nodeContainer);
        }
        $child = new Controller(VmKind::CustomElement, $nodeContainer);
        $child->container = $nodeContainer;
        $child->definition = $definition;
        $child->name = $definition->name;
        $child->lifecycleHooks = $this->hooks->createFor($nodeContainer);
        \Aurelia\Kernel\Registration::instance(Controller::class, $child)->register($nodeContainer);
        $child->viewModel = $type !== null && class_exists($type) && $type !== HtmlOnlyElement::class
            ? $nodeContainer->invoke($type)
            : new HtmlOnlyElement();
        return $child;
    }

    /**
     * True when the class's constructor declares a parameter typed
     * `\Dom\Element` or `\Dom\Node` (nullable and union types included).
     *
     * @param class-string $type
     */
    private static function constructorInjectsDom(string $type): bool
    {
        $ctor = (new \ReflectionClass($type))->getConstructor();
        if ($ctor === null) {
            return false;
        }
        foreach ($ctor->getParameters() as $param) {
            $t = $param->getType();
            $named = $t instanceof \ReflectionUnionType ? $t->getTypes() : ($t === null ? [] : [$t]);
            foreach ($named as $nt) {
                if ($nt instanceof \ReflectionNamedType && !$nt->isBuiltin()
                    && in_array($nt->getName(), [\Dom\Element::class, \Dom\Node::class], true)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Hydrate and activate a routed component into a host element — used
     * by `<au-viewport>`: like `hydrateElement` but driven by an already
     * resolved route node (its container carries the RouteContext).
     *
     * `$beforeBind` runs right after the view model is instantiated and
     * before its bindings — the router uses it for `canLoad`/`loading`.
     * When `$prepared` is given (a controller created ahead of render by
     * `prepareRoutedComponent`, whose `canLoad`/`loading` already ran),
     * it and its view model and lifecycle hooks are reused instead of
     * new ones being created.
     */
    public function activateRoutedComponent(
        ElementComponentDefinition $definition,
        Container $nodeContainer,
        ?object $vm,
        Controller $parentCtrl,
        \Dom\Element $host,
        RenderSession $session,
        ?callable $beforeBind = null,
        ?Controller $prepared = null,
    ): Controller {
        if ($prepared !== null) {
            $child = $prepared;
            $nodeContainer = $child->container;
            $def = $child->definition;
            assert($def instanceof ElementComponentDefinition);
            $definition = $def;
        } else {
            $nodeContainer = $this->resources->registerDependencies($nodeContainer, $definition);
            if ($definition->needsCompile) {
                $definition = $this->compileDefinition($definition, $nodeContainer);
            }
            $child = new Controller(VmKind::CustomElement, $nodeContainer);
            $child->container = $nodeContainer;
            $child->definition = $definition;
            $child->name = $definition->name;
            $child->lifecycleHooks = $this->hooks->createFor($nodeContainer);
            \Aurelia\Kernel\Registration::instance(Controller::class, $child)->register($nodeContainer);
        }
        $child->host = $host;
        $child->container = $nodeContainer;
        $child->parent = $parentCtrl;
        $child->session = $session;
        \Aurelia\Kernel\Registration::instance(\Dom\Element::class, $host)->register($nodeContainer);
        $child->viewModel ??= $vm ?? ($definition->type !== null && class_exists($definition->type)
            ? ($definition->type === HtmlOnlyElement::class ? new HtmlOnlyElement() : $nodeContainer->invoke($definition->type))
            : new HtmlOnlyElement());

        $parentCtrl->addChild($child);
        $session->attach($child, $host);

        $this->callHooks($child, 'hydrating', [$child]);
        $this->callHooks($child, 'hydrated', [$child]);

        if ($definition->viewEngine !== null) {
            $this->viewEngineFor($nodeContainer, $definition);
            $child->view = null;
        } else {
            if ($definition->template === null) {
                $doc = $session->document() ?? \Dom\HTMLDocument::createEmpty();
                $view = new View($doc->createDocumentFragment(), []);
            } else {
                $view = $this->instantiateView($definition, $session);
            }
            $view->session = $session;
            $child->view = $view;
            $this->applySurrogates($child, $definition, $host);
            $this->attachViewNodes($view, $host, $definition);
        }

        $this->callHooks($child, 'created', [$child]);

        if ($beforeBind !== null) {
            $beforeBind($child);
        }

        $bc = $child->viewModel ?? new \stdClass();
        $scope = $parentCtrl->scope ?? Scope::create($bc);
        $this->activate($child, $scope, $session);
        return $child;
    }

    /**
     * Activate a previously hydrated synthetic view.
     */
    public function activateSyntheticViewRows(Controller $ctrl, Scope $scope): void
    {
        $ctrl->scope = $scope;
        $ctrl->isBound = true;
        assert($ctrl->view !== null && $ctrl->session !== null);
        $this->bindAndAttachViewRows($ctrl, $ctrl->view, $scope, $ctrl->session);
        $ctrl->isBoundDone = true;
        $ctrl->isActive = true;
    }

    /**
     * The unified activate for element/attribute controllers:
     * binding -> bind props (in parent scope) -> view rows (own scope) ->
     * bound -> write-back -> attaching -> attached.
     */
    public function activate(Controller $ctrl, Scope $parentScope, RenderSession $session): void
    {
        $vm = $ctrl->viewModel;
        $def = $ctrl->definition;

        // own (boundary) scope for element controllers; attribute
        // controllers share the parent scope
        $scope = $ctrl->kind === VmKind::CustomElement && $vm !== null ? Scope::fromParent($parentScope, $vm, [], true) : $parentScope;
        $ctrl->scope = $scope;

        // prop bindings + row-level bindings on the host are parent-scope
        // expressions and must be bound before the vm's `binding` hook
        // (in aurelia-core they live on the parent controller, which binds
        // before the child activates)
        foreach ($ctrl->bindableBindings as $binding) {
            if ($vm instanceof Resources\TemplateControllers\PromiseController) {
                try {
                    $binding->bind($parentScope);
                } catch (\Throwable $e) {
                    // evaluation exception -> the promise's `catch` branch
                    $vm->value = $e;
                }
            } else {
                $binding->bind($parentScope);
            }
        }
        foreach ($ctrl->bindings as $binding) {
            $binding->bind($parentScope);
        }
        $this->callHooks($ctrl, 'binding', [$ctrl, $ctrl->parent]);
        $ctrl->isBound = true;
        $ctrl->isBoundDone = true;

        // render the element's own view (CEs; TC/CA views are produced by
        // their vm via ViewFactory during 'binding' hooks)
        if ($ctrl->kind === VmKind::CustomElement && $ctrl->view !== null) {
            $this->activateViewRows($ctrl, $ctrl->view, $scope, $session);
        }

        $this->callHooks($ctrl, 'bound', [$ctrl, $ctrl->parent]);

        // from-view/two-way write-back at `bound`, before later targets
        // in the owning template are evaluated
        foreach ($ctrl->bindableBindings as $binding) {
            if ($binding instanceof PropertyBinding && ($binding->mode === BindingMode::fromView || $binding->mode === BindingMode::twoWay)) {
                $binding->writeBack($parentScope);
            }
        }

        $this->callHooks($ctrl, 'attaching', [$ctrl, $ctrl->parent]);
        $ctrl->isActive = true;
        // engine-rendered elements produce their whole view here —
        // after attaching (so hook mutations show) and before attached
        // (so children attach before the parent, Aurelia order)
        if ($def instanceof ElementComponentDefinition && $def->viewEngine !== null) {
            $this->renderEngineView($ctrl);
        }
        $this->callHooks($ctrl, 'attached', [$ctrl]);
    }

    /**
     * Dispatch a single instruction against a target.
     *
     * @param \Dom\Node|RenderLocation $target
     */
    public function applyInstruction(Controller $ctrl, Instruction $instruction, \Dom\Node|RenderLocation $target, RenderSession $session): void
    {
        match (true) {
            $instruction instanceof HydrateElementInstruction => $this->hydrateElement($ctrl, $instruction, $target, $session),
            $instruction instanceof HydrateAttributeInstruction => $this->hydrateAttribute($ctrl, $instruction, $target, $session),
            $instruction instanceof HydrateTemplateControllerInstruction => $this->hydrateTemplateController($ctrl, $instruction, $target, $session),
            $instruction instanceof HydrateLetElementInstruction => $this->hydrateLetElement($ctrl, $instruction, $target),
            $instruction instanceof SetPropertyInstruction => $this->applySetProperty($ctrl, $instruction, $target),
            $instruction instanceof SetAttributeInstruction => $this->applySetAttribute($instruction, $target),
            $instruction instanceof SetClassAttributeInstruction => $this->applySetClass($instruction, $target),
            $instruction instanceof SetStyleAttributeInstruction => $this->applySetStyle($instruction, $target),
            $instruction instanceof InterpolationInstruction => $this->applyInterpolation($ctrl, $instruction, $target),
            $instruction instanceof PropertyBindingInstruction => $this->applyPropertyBinding($ctrl, $instruction, $target),
            $instruction instanceof IteratorBindingInstruction => $this->applyIteratorBinding($ctrl, $instruction, $target),
            $instruction instanceof TextBindingInstruction => $this->applyTextBinding($ctrl, $instruction, $target),
            $instruction instanceof ListenerBindingInstruction => $this->applyListener($ctrl, $instruction, $target),
            $instruction instanceof AttributeBindingInstruction => $this->applyAttributeBinding($ctrl, $instruction, $target),
            $instruction instanceof StylePropertyBindingInstruction => $this->applyStyleProperty($ctrl, $instruction, $target),
            $instruction instanceof LetBindingInstruction => $this->applyLetBinding($ctrl, $instruction),
            $instruction instanceof RefBindingInstruction => $this->applyRefBinding($ctrl, $instruction, $target, $session),
            $instruction instanceof SpreadTransferedBindingInstruction => $this->applySpreadTransfered($ctrl, $instruction, $target),
            $instruction instanceof SpreadElementPropBindingInstruction => $this->applySpreadElementProp($ctrl, $instruction, $target, $session),
            $instruction instanceof SpreadValueBindingInstruction => $this->applySpreadValue($ctrl, $instruction, $target),
            $instruction instanceof \Aurelia\TemplateCompiler\Instruction\MultiAttrInstruction => null,
            default => throw RuntimeHtmlException::create(RuntimeHtmlError::InvalidTemplate, 'unknown instruction type ' . $instruction->type),
        };
    }

    // ------------------------------------------------------------------
    // Hydration
    // ------------------------------------------------------------------

    /** @return array{0: ElementComponentDefinition, 1: Container} */
    private function resolveElementDefinition(Controller $ctrl, HydrateElementInstruction $instruction): array
    {
        $def = $instruction->res;
        if (is_string($def)) {
            $resolved = $this->resources->el($ctrl->container, $def);
            if ($resolved === null) {
                throw RuntimeHtmlException::create(RuntimeHtmlError::NotAComponent, $def);
            }
            $def = $resolved;
        }
        $container = $this->resources->registerDependencies($ctrl->container, $def);
        if ($def->needsCompile) {
            $def = $this->compileDefinition($def, $container);
        }
        return [$def, $container];
    }

    /**
     * Compile a definition through the process-level cache.
     */
    public function compileDefinition(ElementComponentDefinition $def, Container $container): ElementComponentDefinition
    {
        if (!$def->needsCompile) {
            return $def;
        }
        $cache = $container->has(CompiledTemplateCache::class, true)
            ? $container->get(CompiledTemplateCache::class)
            : null;
        if ($cache instanceof CompiledTemplateCache) {
            $cached = $cache->get($def);
            if ($cached !== null) {
                return $cached;
            }
            return $cache->set($def, $this->config->compiler()->compile($def, $container));
        }
        return $this->config->compiler()->compile($def, $container);
    }

    /** @return array{0: AttributeComponentDefinition, 1: Container} */
    private function resolveAttributeDefinition(Controller $ctrl, HydrateAttributeInstruction|HydrateTemplateControllerInstruction $instruction): array
    {
        $def = $instruction->res;
        if (is_string($def)) {
            $resolved = $this->resources->attr($ctrl->container, $def);
            if ($resolved === null) {
                throw RuntimeHtmlException::create(RuntimeHtmlError::NotAComponent, $def);
            }
            $def = $resolved;
        }
        return [$def, $this->resources->registerDependencies($ctrl->container, $def)];
    }

    /**
     * Create the component's own container: a child of the rendering
     * container with the hydration context + view factory registered so
     * constructors can inject them.
     *
     * @return array{0: Container, 1: HydrationContext}
     */
    private function componentContainer(
        Controller $parentCtrl,
        Controller $componentCtrl,
        Instruction $instruction,
        ?RenderLocation $location,
        ?ElementComponentDefinition $componentDef = null,
        ?ViewFactory $viewFactory = null,
        ?\Dom\Element $hostElement = null,
        ?Container $base = null,
    ): array {
        $child = ($base ?? $parentCtrl->container)->createChild();
        $hc = new HydrationContext($parentCtrl, $instruction, $location, $parentCtrl->hydrationContext, $componentDef, $hostElement);
        \Aurelia\Kernel\Registration::instance(HydrationContext::class, $hc)->register($child);
        \Aurelia\Kernel\Registration::instance(Controller::class, $componentCtrl)->register($child);
        if ($location !== null) {
            \Aurelia\Kernel\Registration::instance(Dom\RenderLocation::class, $location)->register($child);
        }
        if ($viewFactory !== null) {
            \Aurelia\Kernel\Registration::instance(ViewFactory::class, $viewFactory)->register($child);
        }
        if ($componentCtrl->host instanceof \Dom\Element) {
            \Aurelia\Kernel\Registration::instance(\Dom\Element::class, $componentCtrl->host)->register($child);
        }
        return [$child, $hc];
    }

    /**
     * @param \Dom\Node|RenderLocation $target
     */
    private function hydrateElement(Controller $ctrl, HydrateElementInstruction $instruction, \Dom\Node|RenderLocation $target, RenderSession $session): void
    {
        [$def, $elContainer] = $this->resolveElementDefinition($ctrl, $instruction);

        if ($def->viewEngine !== null && !empty($instruction->projections)) {
            throw RuntimeHtmlException::create(
                RuntimeHtmlError::EngineProjectionNotSupported,
                $def->name,
                $def->viewEngine,
            );
        }

        $location = $target instanceof RenderLocation ? $target : null;
        $host = $target instanceof \Dom\Element ? $target : ($location?->start->parentNode);
        if ($instruction->containerless && !$target instanceof RenderLocation) {
            throw RuntimeHtmlException::create(RuntimeHtmlError::InvalidContainerless);
        }

        $child = new Controller(VmKind::CustomElement, $elContainer);
        $child->host = $host instanceof \Dom\Element ? $host : null;
        [$componentContainer, $hc] = $this->componentContainer($ctrl, $child, $instruction, $location, $def, null, $child->host, $elContainer);
        $child->container = $componentContainer;
        $child->definition = $def;
        $child->parent = $ctrl;
        $child->session = $session;
        $child->location = $location;
        $child->name = $def->name;
        $child->lifecycleHooks = $this->hooks->createFor($componentContainer);
        $child->hydrationContext = $hc;
        $child->viewModel = $def->type !== null && class_exists($def->type)
            ? ($def->type === HtmlOnlyElement::class ? new HtmlOnlyElement() : $componentContainer->invoke($def->type))
            : new HtmlOnlyElement();

        $ctrl->addChild($child);
        $session->attach($child, $location instanceof RenderLocation ? $location->start : $target);

        $vm = $child->viewModel;
        $this->callHooks($child, 'hydrating', [$child]);
        $this->callHooks($child, 'hydrated', [$child]);

        if ($instruction->captures !== []) {
            $child->capturedAttrs = $instruction->captures;
        }

        if ($def->viewEngine !== null) {
            // engine-rendered element: no DOM view — the engine produces
            // markup during activate(), between `attaching` and `attached`
        } elseif ($def->template === null) {
            // elements that render only via projections (e.g. au-slot) have
            // no compiled template of their own
            $doc = $session->document();
            if ($doc === null) {
                $doc = \Dom\HTMLDocument::createEmpty();
            }
            $view = new View($doc->createDocumentFragment(), []);
            $view->session = $session;
            $child->view = $view;
        } else {
            $view = $this->instantiateView($def, $session);
            $view->session = $session;
            $child->view = $view;
            if ($instruction->containerless) {
                // containerless: compiled content renders into the location
                $location->insert($view->nodes);
            } elseif ($host instanceof \Dom\Element) {
                $this->applySurrogates($child, $def, $host);
                $this->attachViewNodes($view, $host, $def);
            }
        }

        // prop bindings against the vm (evaluated in parent scope at bind)
        if ($vm !== null) {
            foreach ($instruction->props as $prop) {
                $this->bindableInstruction($child, $prop, $vm);
            }
        }

        $this->callHooks($child, 'created', [$child]);
    }

    /**
     * @param \Dom\Node|RenderLocation $target
     */
    private function hydrateAttribute(Controller $ctrl, HydrateAttributeInstruction $instruction, \Dom\Node|RenderLocation $target, RenderSession $session): void
    {
        [$def, $attrContainer] = $this->resolveAttributeDefinition($ctrl, $instruction);
        $host = $target instanceof RenderLocation ? $target->end->parentNode : $target;
        $child = new Controller(VmKind::CustomAttribute, $attrContainer);
        $child->host = $host instanceof \Dom\Element ? $host : ($host instanceof \Dom\Node ? $host : null);
        [$componentContainer, $hc] = $this->componentContainer($ctrl, $child, $instruction, $target instanceof RenderLocation ? $target : null, null, null, $child->host instanceof \Dom\Element ? $child->host : null, $attrContainer);
        $child->container = $componentContainer;
        $child->definition = $def;
        $child->parent = $ctrl;
        $child->session = $session;
        $child->name = $def->name;
        $child->lifecycleHooks = $this->hooks->createFor($componentContainer);
        $child->hydrationContext = $hc;
        $child->viewModel = $def->type !== null && class_exists($def->type)
            ? $componentContainer->invoke($def->type)
            : new \stdClass();
        if ($instruction->alias !== null) {
            $child->name = $instruction->alias;
        }

        $ctrl->addChild($child);
        if ($host instanceof \Dom\Node) {
            $session->attach($child, $host);
        }

        $vm = $child->viewModel;
        $this->callHooks($child, 'hydrating', [$child]);
        $this->callHooks($child, 'hydrated', [$child]);

        if ($vm !== null) {
            foreach ($instruction->props as $prop) {
                $this->bindableInstruction($child, $prop, $vm);
            }
        }

        $this->callHooks($child, 'created', [$child]);
    }

    /**
     * @param \Dom\Node|RenderLocation $target
     */
    private function hydrateTemplateController(Controller $ctrl, HydrateTemplateControllerInstruction $instruction, \Dom\Node|RenderLocation $target, RenderSession $session): void
    {
        if (!$target instanceof RenderLocation) {
            throw RuntimeHtmlException::create(RuntimeHtmlError::InvalidTemplate, 'template controller without render location');
        }
        [$def, $attrContainer] = $this->resolveAttributeDefinition($ctrl, $instruction);
        $innerDef = $instruction->def;
        if ($innerDef !== null && $innerDef->needsCompile) {
            $innerDef = $this->compileDefinition($innerDef, $ctrl->container);
        }

        $viewFactory = new ViewFactory($this, $innerDef ?? new ElementComponentDefinition(''), $ctrl, $target, $session);
        $child = new Controller(VmKind::CustomAttribute, $attrContainer);
        $child->host = $target->end->parentNode instanceof \Dom\Element ? $target->end->parentNode : null;
        [$componentContainer, $hc] = $this->componentContainer($ctrl, $child, $instruction, $target, null, $viewFactory, null, $attrContainer);
        $child->container = $componentContainer;
        $child->definition = $def;
        $child->parent = $ctrl;
        $child->session = $session;
        $child->name = $def->name;
        $child->location = $target;
        $child->lifecycleHooks = $this->hooks->createFor($componentContainer);
        $child->hydrationContext = $hc;
        $child->viewModel = $def->type !== null && class_exists($def->type)
            ? $componentContainer->invoke($def->type)
            : new \stdClass();
        if ($instruction->alias !== null) {
            $child->name = $instruction->alias;
        }

        // link() for chainable TCs (else -> if, case -> switch, then ->
        // promise): the hydrating controller's most recent row child is
        // the linking sibling
        $vm0 = $child->viewModel;
        if (method_exists($vm0, 'link')) {
            $vm0->link($ctrl, $child, $target->end, $instruction);
        }

        $ctrl->addChild($child);
        $session->attach($child, $target->start);

        $vm = $child->viewModel;
        $this->callHooks($child, 'hydrating', [$child]);
        $this->callHooks($child, 'hydrated', [$child]);

        if ($vm !== null) {
            foreach ($instruction->props as $prop) {
                $this->bindableInstruction($child, $prop, $vm);
            }
        }

        $this->callHooks($child, 'created', [$child]);
    }

    private function hydrateLetElement(Controller $ctrl, HydrateLetElementInstruction $instruction, \Dom\Node|RenderLocation $target): void
    {
        if ($target instanceof \Dom\Node) {
            $target->parentNode?->removeChild($target);
        }
        foreach ($instruction->instructions as $letBinding) {
            $ctrl->addBinding(new LetBinding(
                $ctrl,
                $ctrl->container,
                $letBinding->from,
                $letBinding->to,
                $instruction->toBindingContext,
            ));
        }
    }

    /**
     * Create a bindable-target binding for a prop instruction against a
     * component view model.
     */
    private function bindableInstruction(Controller $childCtrl, Instruction $prop, object $vm): void
    {
        switch (true) {
            case $prop instanceof PropertyBindingInstruction:
            case $prop instanceof IteratorBindingInstruction:
                $from = $prop instanceof IteratorBindingInstruction ? $prop->forOf : $prop->from;
                if (is_string($from)) {
                    $type = $prop instanceof IteratorBindingInstruction
                        ? \Aurelia\ExpressionParser\ExpressionType::IsIterator
                        : \Aurelia\ExpressionParser\ExpressionType::IsProperty;
                    $from = $childCtrl->container->get(\Aurelia\ExpressionParser\ExpressionParser::class)->parse($from, $type);
                }
                $binding = new PropertyBinding($childCtrl, $childCtrl->container, $from, $vm, $prop->to, $prop->mode ?? BindingMode::toView);
                $childCtrl->bindableBindings[] = $binding;
                break;
            case $prop instanceof InterpolationInstruction:
                $binding = new InterpolationBinding($childCtrl, $childCtrl->container, $prop->from, $vm, $prop->to, BindingMode::toView);
                $childCtrl->bindableBindings[] = $binding;
                break;
            case $prop instanceof SetPropertyInstruction:
                $bindable = $childCtrl->definition?->bindables[$prop->to] ?? null;
                $vm->{$bindable->name ?? $prop->to} = $bindable !== null ? $bindable->coerce($prop->value) : $prop->value;
                break;
            case $prop instanceof SpreadValueBindingInstruction:
                $binding = new SpreadValueBinding($childCtrl, $childCtrl->container, $prop->from ?? '', $vm, '', BindingMode::toView);
                $childCtrl->bindableBindings[] = $binding;
                break;
            case $prop instanceof SpreadElementPropBindingInstruction:
                $this->bindableInstruction($childCtrl, $prop->instruction, $vm);
                break;
            default:
                // other instruction types land on the ctrl's bindings
                $host = $childCtrl->host ?? $childCtrl->location?->end;
                if ($host !== null && $childCtrl->session !== null) {
                    $this->applyInstruction($childCtrl, $prop, $host, $childCtrl->session);
                }
        }
    }

    // ------------------------------------------------------------------
    // Leaf instructions
    // ------------------------------------------------------------------

    private function applySetProperty(Controller $ctrl, SetPropertyInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        if ($target instanceof \Dom\Element) {
            DomWriter::setValue($ctrl, $target, $i->to, $i->value);
        }
    }

    private function applySetAttribute(SetAttributeInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        if ($target instanceof \Dom\Element) {
            DomWriter::setAttributeValue($target, $i->to, $i->value);
        }
    }

    private function applySetClass(SetClassAttributeInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        if ($target instanceof \Dom\Element) {
            $target->setAttribute('class', $i->value);
        }
    }

    private function applySetStyle(SetStyleAttributeInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        if ($target instanceof \Dom\Element) {
            $target->setAttribute('style', $i->value);
        }
    }

    private function applyInterpolation(Controller $ctrl, InterpolationInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        $ctrl->addBinding(new InterpolationBinding($ctrl, $ctrl->container, $i->from, $target instanceof RenderLocation ? $target->end : $target, $i->to, BindingMode::toView));
    }

    private function applyPropertyBinding(Controller $ctrl, PropertyBindingInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        $ctrl->addBinding(new PropertyBinding($ctrl, $ctrl->container, $i->from, $target instanceof RenderLocation ? $target->end : $target, $i->to, $i->mode));
    }

    private function applyIteratorBinding(Controller $ctrl, IteratorBindingInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        $ctrl->addBinding(new PropertyBinding($ctrl, $ctrl->container, $i->forOf, $target instanceof RenderLocation ? $target->end : $target, $i->to, BindingMode::toView));
    }

    private function applyTextBinding(Controller $ctrl, TextBindingInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        $ctrl->addBinding(new ContentBinding($ctrl, $ctrl->container, $i->from, $target instanceof RenderLocation ? $target->end : $target, 'textContent', BindingMode::toView));
    }

    private function applyListener(Controller $ctrl, ListenerBindingInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        $ctrl->addBinding(new ListenerBinding($ctrl, $ctrl->container, $i->from, $target instanceof RenderLocation ? $target->end : $target, $i->to, BindingMode::toView));
    }

    private function applyAttributeBinding(Controller $ctrl, AttributeBindingInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        if ($i->attr === 'class' && $i->to !== 'class') {
            // `.class` command: toggle the class named by `to`
            $binding = new class($ctrl, $ctrl->container, $i->from, $target instanceof RenderLocation ? $target->end : $target, $i->to, BindingMode::toView) extends Binding {
                protected function updateTarget(mixed $value): void
                {
                    if ($this->target instanceof \Dom\Element) {
                        DomWriter::toggleClass($this->target, $this->targetProperty, $value);
                    }
                }
            };
            $ctrl->addBinding($binding);
            return;
        }
        if ($i->attr === 'style' && $i->to !== 'style') {
            $binding = new class($ctrl, $ctrl->container, $i->from, $target instanceof RenderLocation ? $target->end : $target, $i->to, BindingMode::toView) extends Binding {
                protected function updateTarget(mixed $value): void
                {
                    if ($this->target instanceof \Dom\Element) {
                        DomWriter::setStyleProperty($this->target, $this->targetProperty, $value);
                    }
                }
            };
            $ctrl->addBinding($binding);
            return;
        }
        $ctrl->addBinding(new AttributeBinding($ctrl, $ctrl->container, $i->from, $target instanceof RenderLocation ? $target->end : $target, $i->to, $i->attr));
    }

    private function applyStyleProperty(Controller $ctrl, StylePropertyBindingInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        $binding = new class($ctrl, $ctrl->container, $i->from, $target instanceof RenderLocation ? $target->end : $target, $i->to, BindingMode::toView) extends Binding {
            protected function updateTarget(mixed $value): void
            {
                if ($this->target instanceof \Dom\Element) {
                    DomWriter::setStyleProperty($this->target, $this->targetProperty, $value);
                }
            }
        };
        $ctrl->addBinding($binding);
    }

    private function applyLetBinding(Controller $ctrl, LetBindingInstruction $i): void
    {
        $ctrl->addBinding(new LetBinding($ctrl, $ctrl->container, $i->from, $i->to, false));
    }

    private function applyRefBinding(Controller $ctrl, RefBindingInstruction $i, \Dom\Node|RenderLocation $target, RenderSession $session): void
    {
        $refHost = $target instanceof RenderLocation ? $target->end->parentNode : $target;
        $refTarget = $ctrl->getRefTarget($i->to, $refHost ?? $target->end, $session);
        $ctrl->addBinding(new RefBinding($ctrl, $ctrl->container, $i->from, $refTarget, $i->to, BindingMode::toView));
    }

    private function applySpreadTransfered(Controller $ctrl, SpreadTransferedBindingInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        // find the enclosing CE's captured attrs and recompile them for
        // this target
        $ce = $ctrl;
        while ($ce !== null && $ce->kind !== VmKind::CustomElement) {
            $ce = $ce->parent;
        }
        if ($ce === null || $ce->capturedAttrs === null || $ce->capturedAttrs === []) {
            return;
        }
        $def = $ce->definition;
        $compiled = $target instanceof \Dom\Element && $def instanceof ElementComponentDefinition
            ? $this->config->compiler()->compileSpread($def, $ce->capturedAttrs, $ctrl->container, $target)
            : [];
        // captured attrs come from the host element's (outer) scope —
        // bind transferred bindings there, not in the element's view scope
        $outerScope = $ctrl->scope;
        if ($ce->parent !== null && $ce->parent->scope !== null) {
            $outerScope = $ce->parent->scope;
        }
        if ($ce->scope !== null && $ce->scope->parent !== null) {
            $outerScope = $ce->scope->parent;
        }
        $session = $ctrl->session ?? new RenderSession();
        $bound = count($ctrl->bindings);
        foreach ($compiled as $ins) {
            $this->applyInstruction($ctrl, $ins, $target, $session);
        }
        if ($outerScope !== null) {
            $pending = array_reverse(array_slice($ctrl->bindings, $bound));
            $ctrl->bindings = array_slice($ctrl->bindings, 0, $bound);
            foreach ($pending as $binding) {
                $binding->bind($outerScope);
            }
        }
    }

    private function applySpreadElementProp(Controller $ctrl, SpreadElementPropBindingInstruction $i, \Dom\Node|RenderLocation $target, RenderSession $session): void
    {
        $this->applyInstruction($ctrl, $i->instruction, $target, $session);
    }

    private function applySpreadValue(Controller $ctrl, SpreadValueBindingInstruction $i, \Dom\Node|RenderLocation $target): void
    {
        $ctrl->addBinding(new SpreadValueBinding($ctrl, $ctrl->container, $i->from ?? '', $target instanceof RenderLocation ? $target->end : $target, '', BindingMode::toView));
    }

    // ------------------------------------------------------------------

    /**
     * Attach a view's (cloned) nodes to their render target: inside the
     * host element, or inside a declarative shadow template.
     *
     * @param \Dom\Node $host
     */
    private function attachViewNodes(View $view, \Dom\Node $host, ElementComponentDefinition $definition): void
    {
        if ($definition->shadowOptions !== null && $host instanceof \Dom\Element) {
            // Declarative Shadow DOM: PHP's Dom API cannot append real child
            // nodes to a <template> (they do not serialize), so write markup.
            $doc = $host->ownerDocument;
            if ($doc === null) {
                return;
            }
            $shadow = $doc->createElement('template');
            $mode = $definition->shadowOptions['mode'];
            $shadow->setAttribute('shadowrootmode', (string) $mode);
            // declarative shadow root must be the host's first child
            if ($host->firstChild !== null) {
                $host->insertBefore($shadow, $host->firstChild);
            } else {
                $host->appendChild($shadow);
            }
            // bindings mutate the view's nodes after attach; serialize the
            // finished fragment into the template at flush time
            if ($view->session !== null) {
                $view->session->pendingShadows[] = [$view->nodes, $shadow];
            }
            return;
        }
        while (($child = $view->nodes->firstChild) !== null) {
            $host->appendChild($child);
        }
    }

    /**
     * Apply surrogate instructions (attributes on the root <template> of a
     * component template) to the host element.
     */
    private function applySurrogates(Controller $ctrl, ElementComponentDefinition $definition, \Dom\Element $host): void
    {
        foreach ($definition->surrogates as $instruction) {
            $this->applyInstruction($ctrl, $instruction, $host, $ctrl->session ?? new RenderSession());
        }
    }

    /**
     * Invoke a lifecycle hook on the view model and registered
     * #[LifecycleHooks] providers. $args always start with the controller;
     * providers receive the view model first.
     */
    /** @param list<mixed> $args */
    private function callHooks(Controller $ctrl, string $hook, array $args): void
    {
        $vm = $ctrl->viewModel;
        foreach ($ctrl->lifecycleHooks as $provider) {
            if (method_exists($provider, $hook)) {
                $provider->{$hook}($vm, ...$args);
            }
        }
        if ($vm !== null && method_exists($vm, $hook)) {
            $vm->{$hook}(...$args);
        }
    }

    // ------------------------------------------------------------------
    // View engines + string-mode child rendering
    // ------------------------------------------------------------------

    /**
     * Resolve + assert the view engine a definition needs.
     */
    private function viewEngineFor(Container $container, ElementComponentDefinition $definition): ViewEngineInterface
    {
        $engine = $container->get(ViewEngines::class)->get((string) $definition->viewEngine);
        if (!$engine instanceof ViewEngineInterface) {
            throw RuntimeHtmlException::create(
                RuntimeHtmlError::ViewEngineNotRegistered,
                $definition->templateFile ?? $definition->name,
                (string) $definition->viewEngine,
            );
        }
        return $engine;
    }

    /**
     * Run the controller's view engine and insert the output into its DOM
     * host (or render location). Called between `attaching` and
     * `attached`; the rendered string is captured on the controller for
     * `renderComponent` callers.
     */
    private function renderEngineView(Controller $ctrl): void
    {
        $def = $ctrl->definition;
        if (!$def instanceof ElementComponentDefinition || $def->viewEngine === null) {
            return;
        }
        $engine = $this->viewEngineFor($ctrl->container, $def);
        $html = $engine->render($ctrl, $ctrl->engineSlots);
        if ($def->shadowOptions !== null) {
            // declarative shadow root, same shape as the .html path
            $html = '<template shadowrootmode="' . (string) $def->shadowOptions['mode'] . '">'
                . $html . '</template>';
        }
        $ctrl->engineOutput = $html;
        $this->insertEngineOutput($ctrl, $html);
    }

    /**
     * Parse engine output into the controller's host element (element
     * context, so table/select content parses correctly) or insert it at
     * its render location for containerless elements.
     */
    private function insertEngineOutput(Controller $ctrl, string $html): void
    {
        if ($ctrl->host instanceof \Dom\Element) {
            $ctrl->host->innerHTML = $html;
            return;
        }
        $location = $ctrl->location;
        if ($location === null) {
            return;
        }
        $parent = $location->end->parentNode;
        $doc = $location->end->ownerDocument;
        if ($doc === null || $parent === null) {
            return;
        }
        $contextTag = $parent instanceof \Dom\Element ? strtolower($parent->nodeName) : 'div';
        $fragment = self::parseFragment($doc, $html, $contextTag);
        $parent->insertBefore($fragment, $location->end);
    }

    /**
     * Parse an HTML fragment in the context of $contextTag (defaults to
     * `div`), returning the detached fragment.
     */
    private static function parseFragment(\Dom\Document $doc, string $html, string $contextTag = 'div'): \Dom\DocumentFragment
    {
        $tag = preg_match('/^[a-z][a-z0-9]*$/', $contextTag) === 1 ? $contextTag : 'div';
        $tmp = $doc->createElement($tag);
        $tmp->innerHTML = $html;
        $fragment = $doc->createDocumentFragment();
        while ($tmp->firstChild !== null) {
            $fragment->appendChild($tmp->firstChild);
        }
        return $fragment;
    }

    /**
     * Assign literal prop values to a component view model, coercing
     * through its bindable definitions.
     *
     * @param array<string, mixed> $props
     */
    private function assignProps(object $vm, ElementComponentDefinition $definition, array $props): void
    {
        $byProp = [];
        foreach ($definition->bindables as $bindable) {
            $byProp[$bindable->name] = $bindable;
        }
        foreach ($props as $prop => $value) {
            $bindable = $byProp[$prop] ?? null;
            $vm->{$bindable->name ?? $prop} = $bindable !== null ? $bindable->coerce($value) : $value;
        }
    }

    /**
     * Render a component to a string — the engine-agnostic child-render
     * API used by view engines (component tags, `viewport()`,
     * `au-compose`) and usable by any engine.
     *
     * Engine definitions (`viewEngine !== null`) render without a DOM;
     * `.html` definitions render into a detached host with their own
     * RenderSession (slot HTML projects into `<au-slot>` as static
     * already-compiled definitions). The result is the host tag (unless
     * containerless) plus its content.
     *
     * @param array<string, mixed> $props property name => value; coerced via BindableDefinition
     * @param array<string, mixed> $hostAttributes plain attributes rendered on the host tag
     * @param array<string, string> $slots slot name => rendered HTML
     * @param Container|null $container routed-node container; default: component container derived from $parent
     * @param callable|null $beforeBind router canLoad/loading, same as activateRoutedComponent
     * @param object|null $viewModel au-compose with an instance
     */
    public function renderComponent(
        Controller $parent,
        ElementComponentDefinition $definition,
        array $props = [],
        array $hostAttributes = [],
        array $slots = [],
        ?Container $container = null,
        ?callable $beforeBind = null,
        ?object $viewModel = null,
        ?Controller $prepared = null,
        bool $wrapHost = true,
    ): string {
        if ($definition->viewEngine !== null) {
            $ctrl = $this->hydrateEngineComponent($parent, $definition, $props, $slots, $container, $viewModel, $beforeBind, $prepared);
            $session = $parent->session ?? new RenderSession();
            $bc = $ctrl->viewModel ?? new \stdClass();
            $this->activate($ctrl, $parent->scope ?? Scope::create($bc), $session);
            $html = $ctrl->engineOutput ?? '';
            if ($definition->containerless || !$wrapHost) {
                return $html;
            }
            return self::openTag($definition->name, $hostAttributes) . $html . '</' . $definition->name . '>';
        }

        return $this->renderDomComponent($parent, $definition, $props, $hostAttributes, $slots, $container, $beforeBind, $viewModel, $prepared, $wrapHost);
    }

    /**
     * Create (hydrate) an engine-rendered component controller — the DOM
     * parts of hydrateElement stripped: component container, hydration
     * context, lifecycle hooks, view model, then literal props and
     * `created`. `activate()` performs binding → render → attached.
     *
     * @param array<string, mixed> $props
     * @param array<string, string> $slots
     */
    private function hydrateEngineComponent(
        Controller $parent,
        ElementComponentDefinition $definition,
        array $props,
        array $slots,
        ?Container $container,
        ?object $viewModel,
        ?callable $beforeBind,
        ?Controller $prepared = null,
    ): Controller {
        // a prepared routed controller already owns a registered
        // container, definition, lifecycle hooks and view model
        if ($prepared !== null) {
            $elContainer = $prepared->container;
            $def = $prepared->definition;
            assert($def instanceof ElementComponentDefinition);
            $definition = $def;
        } else {
            $elContainer = $this->resources->registerDependencies($container ?? $parent->container, $definition);
        }
        $instruction = new HydrateElementInstruction($definition, [], null, false, []);
        $child = $prepared ?? new Controller(VmKind::CustomElement, $elContainer);
        [$componentContainer, $hc] = $this->componentContainer($parent, $child, $instruction, null, $definition, null, null, $elContainer);
        $child->container = $componentContainer;
        $child->definition = $definition;
        $child->parent = $parent;
        $child->session = $parent->session;
        $child->name = $definition->name;
        if ($prepared === null) {
            $child->lifecycleHooks = $this->hooks->createFor($componentContainer);
        }
        $child->hydrationContext = $hc;
        $child->engineSlots = $slots;
        $child->viewModel ??= $viewModel ?? ($definition->type !== null && class_exists($definition->type)
            ? ($definition->type === HtmlOnlyElement::class ? new HtmlOnlyElement() : $componentContainer->invoke($definition->type))
            : new HtmlOnlyElement());

        $parent->addChild($child);

        if ($child->viewModel !== null) {
            $this->assignProps($child->viewModel, $definition, $props);
        }
        $this->callHooks($child, 'hydrating', [$child]);
        $this->callHooks($child, 'hydrated', [$child]);
        $this->callHooks($child, 'created', [$child]);
        if ($beforeBind !== null) {
            $beforeBind($child);
        }
        return $child;
    }

    /**
     * Render an `.html` component into a detached host element with its
     * own RenderSession, flush it, and serialize. Twig (or any engine)
     * uses this to embed Aurelia-syntax components; slots project into
     * `<au-slot>` as static, already-compiled definitions.
     *
     * @param array<string, mixed> $props
     * @param array<string, mixed> $hostAttributes
     * @param array<string, string> $slots
     */
    private function renderDomComponent(
        Controller $parent,
        ElementComponentDefinition $definition,
        array $props,
        array $hostAttributes,
        array $slots,
        ?Container $container,
        ?callable $beforeBind,
        ?object $viewModel,
        ?Controller $prepared = null,
        bool $wrapHost = true,
    ): string {
        if ($prepared !== null) {
            $elContainer = $prepared->container;
            $def = $prepared->definition;
            assert($def instanceof ElementComponentDefinition);
            $definition = $def;
        } else {
            $elContainer = $this->resources->registerDependencies($container ?? $parent->container, $definition);
            if ($definition->needsCompile) {
                $definition = $this->compileDefinition($definition, $elContainer);
            }
        }

        $doc = \Dom\HTMLDocument::createEmpty();
        $session = new RenderSession();
        $session->rootNode = $doc;

        $host = $doc->createElement($definition->name !== '' ? $definition->name : 'div');
        foreach ($hostAttributes as $attr => $value) {
            if ($value === false || $value === null) {
                continue;
            }
            if ($value === true) {
                $host->setAttribute($attr, '');
            } else {
                $host->setAttribute($attr, (string) $value);
            }
        }

        // slot HTML -> static projection definitions on the synthesized
        // hydrate instruction — `<au-slot>` inside the component resolves
        // them exactly like compiled projections (parent-context scope)
        $projections = null;
        if ($slots !== []) {
            $projections = [];
            foreach ($slots as $slotName => $slotHtml) {
                $projections[$slotName] = new ElementComponentDefinition(
                    name: 'projection-' . $slotName,
                    template: self::parseFragment($doc, $slotHtml),
                    needsCompile: false,
                    instructions: [],
                );
            }
        }
        $instruction = new HydrateElementInstruction(
            $definition,
            [],
            $projections,
            $definition->containerless,
            [],
        );

        $child = $prepared ?? new Controller(VmKind::CustomElement, $elContainer);
        $child->host = $host;
        [$componentContainer, $hc] = $this->componentContainer($parent, $child, $instruction, null, $definition, null, $host, $elContainer);
        $child->container = $componentContainer;
        $child->definition = $definition;
        $child->parent = $parent;
        $child->session = $session;
        $child->name = $definition->name;
        if ($prepared === null) {
            $child->lifecycleHooks = $this->hooks->createFor($componentContainer);
        }
        $child->hydrationContext = $hc;
        $child->viewModel ??= $viewModel ?? ($definition->type !== null && class_exists($definition->type)
            ? ($definition->type === HtmlOnlyElement::class ? new HtmlOnlyElement() : $componentContainer->invoke($definition->type))
            : new HtmlOnlyElement());

        $parent->addChild($child);
        $session->attach($child, $host);

        $this->callHooks($child, 'hydrating', [$child]);
        $this->callHooks($child, 'hydrated', [$child]);

        if ($definition->template !== null) {
            $view = $this->instantiateView($definition, $session);
            $view->session = $session;
            $child->view = $view;
            $this->applySurrogates($child, $definition, $host);
            $this->attachViewNodes($view, $host, $definition);
        } else {
            $view = new View($doc->createDocumentFragment(), []);
            $view->session = $session;
            $child->view = $view;
        }

        if ($child->viewModel !== null) {
            $this->assignProps($child->viewModel, $definition, $props);
        }
        $this->callHooks($child, 'created', [$child]);
        if ($beforeBind !== null) {
            $beforeBind($child);
        }

        $bc = $child->viewModel ?? new \stdClass();
        $scope = $parent->scope ?? Scope::create($bc);
        $this->activate($child, $scope, $session);
        $this->flushPending($session);

        OutputNormalizer::clean($host);
        return ($definition->containerless || !$wrapHost) ? $host->innerHTML : (string) $doc->saveHtml($host);
    }

    /**
     * `<name attr="v" bare>` — `false`/`null` attributes are skipped,
     * `true` is bare, other values are stringified and escaped.
     *
     * @param array<string, mixed> $attrs
     */
    private static function openTag(string $name, array $attrs): string
    {
        $tag = '<' . $name;
        foreach ($attrs as $attr => $value) {
            if ($value === false || $value === null) {
                continue;
            }
            if ($value === true) {
                $tag .= ' ' . $attr;
            } else {
                $tag .= ' ' . $attr . '="' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            }
        }
        return $tag . '>';
    }
}
