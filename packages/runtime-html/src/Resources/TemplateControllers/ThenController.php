<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\RuntimeHtmlError;
use Aurelia\RuntimeHtml\RuntimeHtmlException;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * `then[.from-view="name"]` inside a `promise` — renders on fulfillment;
 * `name` exposes the resolved value in the view's override context.
 */
#[TemplateController(name: 'then', bindables: ['value' => ['mode' => 'fromView']])]
final class ThenController
{
    public mixed $value = null;

    private ?Controller $ctrl = null;

    public function __construct(
        public readonly ViewFactory $factory,
    ) {
    }


    public function createView(Controller $initiator, Scope $scope, mixed $resolved): void
    {
        $this->value = $resolved;
        // push the resolved value through the from-view `value` binding into
        // the scope local (`then.from-view="name"`) — server-side stand-in
        // for observer notification on `value`
        if ($this->ctrl !== null) {
            foreach ($this->ctrl->bindableBindings as $binding) {
                if ($binding instanceof \Aurelia\RuntimeHtml\Binding\PropertyBinding
                    && $binding->target === $this
                    && $binding->targetProperty === 'value'
                ) {
                    $binding->writeBack($scope);
                }
            }
        }
        $this->factory->create($this->ctrl ?? $initiator, $scope);
    }

    public function link(Controller $hydratingController, Controller $childController, \Dom\Node $target, mixed $instruction): void
    {
        $this->ctrl = $childController;
        $promise = PromiseLink::find($hydratingController);
        if (!$promise instanceof PromiseController) {
            throw RuntimeHtmlException::create(RuntimeHtmlError::PromiseInvalidUsage);
        }
        $promise->fulfilled = $this;
    }
}
