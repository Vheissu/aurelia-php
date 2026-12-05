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
 * `pending` inside a `promise` — renders while a `wait()`-able promise
 * value is outstanding.
 */
#[TemplateController(name: 'pending', bindables: ['value'])]
final class PendingController
{
    private ?Controller $ctrl = null;

    public function __construct(
        public readonly ViewFactory $factory,
    ) {
    }

    public function createView(Controller $initiator, Scope $scope): void
    {
        $this->factory->create($this->ctrl ?? $initiator, $scope);
    }

    public function link(Controller $hydratingController, Controller $childController, \Dom\Node $target, mixed $instruction): void
    {
        $this->ctrl = $childController;
        $promise = PromiseLink::find($hydratingController);
        if (!$promise instanceof PromiseController) {
            throw RuntimeHtmlException::create(RuntimeHtmlError::PromiseInvalidUsage);
        }
        $promise->pending = $this;
    }
}
