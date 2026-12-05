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
 * `catch[.from-view="err"]` inside a `promise` — renders on a Throwable
 * value or an evaluation exception.
 */
#[TemplateController(name: 'catch', bindables: ['value' => ['mode' => 'fromView']])]
final class CatchController
{
    public mixed $value = null;

    private ?Controller $ctrl = null;

    public function __construct(
        public readonly ViewFactory $factory,
    ) {
    }

    public function createView(Controller $initiator, Scope $scope, \Throwable $error): void
    {
        $this->value = $error;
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
        $promise->rejected = $this;
    }
}
