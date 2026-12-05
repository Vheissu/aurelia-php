<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * `promise.bind="expr"` — sync semantics: a value -> `then` view (with
 * `then.from-view` naming the resolved local); a Throwable or an
 * evaluation exception -> `catch` view; objects exposing `wait()` are
 * awaited; `pending` renders only while a wait is outstanding (never for
 * a plain value).
 */
#[TemplateController(name: 'promise', bindables: ['value'])]
final class PromiseController
{
    public mixed $value = null;

    public ?PendingController $pending = null;
    public ?ThenController $fulfilled = null;
    public ?CatchController $rejected = null;

    public ?Controller $view = null;

    public function __construct(
        public readonly ViewFactory $factory,
    ) {
    }

    /**
     * Hydrate the def wrapping pending/then/catch so they register.
     */
    public function link(Controller $hydratingController, Controller $childController, \Dom\Node $target, mixed $instruction): void
    {
        $this->view = $this->factory->hydrate($childController);
    }

    public function attaching(Controller $initiator, ?Controller $parent): void
    {
        $scope = $initiator->scope;
        if ($scope === null) {
            return;
        }
        $view = $this->view ??= $this->factory->hydrate($initiator);
        // the wrapped view and the then/catch views bind against a fresh
        // child scope (TS viewScope) so `then="v"`/`catch="e"` write into
        // that context, never the component view model
        $bc = [];
        $viewScope = Scope::fromParent($scope, $bc);
        $this->factory->activate($view, $viewScope);

        try {
            $resolved = $this->value;
            if (is_object($resolved) && method_exists($resolved, 'wait')) {
                // sync render: pending never materialises because wait()
                // resolves in the same pass
                $resolved = $resolved->wait();
            }
            if ($resolved instanceof \Throwable) {
                $this->rejected?->createView($initiator, $viewScope, $resolved);
            } else {
                $this->fulfilled?->createView($initiator, $viewScope, $resolved);
            }
        } catch (\Throwable $e) {
            $this->rejected?->createView($initiator, $viewScope, $e);
        }
    }
}
