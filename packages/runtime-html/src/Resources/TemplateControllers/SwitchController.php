<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * `switch.bind="expr"` — hydrates its content view at link time (so nested
 * `case`/`default-case` controllers register), then at `attaching`
 * activates it and swaps in the matching case views.
 */
#[TemplateController(name: 'switch', bindables: ['value'])]
final class SwitchController
{
    public mixed $value = null;

    /** @var list<CaseController|DefaultCaseController> */
    public array $cases = [];

    public ?Controller $view = null;

    public function __construct(
        public readonly ViewFactory $factory,
    ) {
    }

    /**
     * Hydrates the switch's own def (the element wrapping the cases) so
     * the inner `case`/`default-case` controllers hydrate and link.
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
        $this->factory->activate($view, $scope);
        $this->swap($initiator, $scope);
    }

    private function swap(Controller $initiator, \Aurelia\Runtime\Scope $scope): void
    {
        $default = null;
        $matched = false;
        foreach ($this->cases as $case) {
            if ($case instanceof DefaultCaseController) {
                $default ??= $case;
                continue;
            }
            if (!$matched && $case->isMatch($this->value)) {
                $matched = true;
            }
            if ($matched) {
                $case->activateView($initiator, $scope);
                if (!$case->getFallThrough()) {
                    return;
                }
            }
        }
        if (!$matched && $default !== null) {
            $default->activateView($initiator, $scope);
        }
    }
}
