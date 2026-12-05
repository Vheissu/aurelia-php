<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * `with.bind="expr"` — renders its view with `expr` as the binding
 * context (Scope::fromParent).
 */
#[TemplateController(name: 'with', bindables: ['value'])]
final class WithController
{
    public mixed $value = null;

    public function __construct(
        private readonly ViewFactory $factory,
    ) {
    }

    public function binding(Controller $initiator, ?Controller $parent): void
    {
        $scope = $initiator->scope;
        if ($scope === null) {
            return;
        }
        $bc = $this->value ?? [];
        $this->factory->create($initiator, Scope::fromParent($scope, $bc));
    }
}
