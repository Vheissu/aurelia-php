<?php

declare(strict_types=1);

namespace Aurelia\Dialog;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\RuntimeHtml\Definitions;
use Aurelia\TemplateCompiler\ElementComponentDefinition;



/**
 * Opens dialogs during a request. `open()` validates settings, runs
 * `canActivate`/`activate` on the dialog component immediately, and queues
 * the render; `DialogRenderTask` (an `activated` AppTask) appends each
 * opened dialog as a `<dialog open>` at the end of `<body>`.
 *
 * One instance exists per request container — `DialogConfiguration`
 * registers it in a `creating` AppTask.
 */
final class DialogService
{
    /** @var list<DialogController> */
    private array $dlgs = [];

    /** @var list<array{controller: DialogController, vm: ?object, def: ElementComponentDefinition, container: Container}> */
    private array $pending = [];

    /**
     * @param array<string, mixed> $baseSettings
     */
    public function __construct(
        private readonly Container $container,
        private readonly DialogGlobalSettings $globalSettings,
        private readonly array $baseSettings = [],
        private readonly ?DialogService $parent = null,
    ) {
    }

    /**
     * @return list<DialogController> the currently open dialog controllers
     */
    public function controllers(): array
    {
        return ($this->parent ?? $this)->dlgs;
    }

    /**
     * Opens a new dialog.
     *
     * @param array<string, mixed> $settings see DialogSettings for keys.
     */
    public function open(array $settings): DialogOpenResult
    {
        $s = DialogSettings::from($this->globalSettings, $this->baseSettings, $settings)->validate()->load();

        $container = $s->container ?? $this->container->createChild();
        $controller = new DialogController($s, $s->model);
        Registration::instance(DialogController::class, $controller)->register($container);

        $vm = null;
        $def = null;
        $component = $s->component;
        if (is_string($component) && class_exists($component)) {
            $def = Definitions::elementDefinition($component);
            $vm = $container->invoke($component);
        } elseif (is_object($component) && !$component instanceof \Closure) {
            $vm = $component;
            $def = Definitions::elementDefinition($component::class);
        }

        if ($s->template !== null) {
            if ($def !== null) {
                $def = clone $def;
                $def->template = $s->template;
                $def->needsCompile = true;
            } else {
                $def = new ElementComponentDefinition(
                    name: 'au-dialog-anonymous',
                    template: $s->template,
                    needsCompile: true,
                );
            }
        }
        if ($def === null) {
            throw DialogException::create(DialogError::SettingsInvalid);
        }

        if ($vm !== null && method_exists($vm, 'canActivate')
            && $vm->canActivate($s->model) === false) {
            return DialogOpenResult::cancelled($controller);
        }
        if ($vm !== null && method_exists($vm, 'activate')) {
            $vm->activate($s->model);
        }
        // ok()/cancel()/error() inside activate() closes before render
        if ($controller->closed) {
            return $controller->status === 'cancel'
                ? DialogOpenResult::cancelled($controller, $controller->value)
                : DialogOpenResult::closed($controller);
        }

        $root = $this->parent ?? $this;
        $root->dlgs[] = $controller;
        $root->pending[] = [
            'controller' => $controller,
            'vm' => $vm,
            'def' => $def,
            'container' => $container,
        ];
        return DialogOpenResult::opened($controller);
    }

    /**
     * Marks every open dialog cancelled; returns the affected controllers.
     *
     * @return list<DialogController>
     */
    public function closeAll(): array
    {
        $root = $this->parent ?? $this;
        $closed = [];
        foreach ($root->dlgs as $controller) {
            if (!$controller->closed) {
                $controller->cancel();
            }
            $closed[] = $controller;
        }
        $root->dlgs = [];
        $root->pending = [];
        return $closed;
    }

    /**
     * A service sharing this container with additional base settings —
     * merged between the global settings and each `open()` call. Opened
     * dialogs queue on the root service so `DialogRenderTask` renders
     * them.
     *
     * @param array<string, mixed> $baseSettings
     */
    public function createChild(array $baseSettings): self
    {
        return new self(
            $this->container,
            $this->globalSettings,
            array_merge($this->baseSettings, $baseSettings),
            $this->parent ?? $this,
        );
    }

    /**
     * Drains the queued dialogs for the render task.
     *
     * @internal
     * @return list<array{controller: DialogController, vm: ?object, def: ElementComponentDefinition, container: Container}>
     */
    public function drainPending(): array
    {
        $root = $this->parent ?? $this;
        $pending = $root->pending;
        $root->pending = [];
        return $pending;
    }
}
