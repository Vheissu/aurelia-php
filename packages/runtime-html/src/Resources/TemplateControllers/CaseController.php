<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\RuntimeHtmlError;
use Aurelia\RuntimeHtml\RuntimeHtmlException;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * `case.bind="x"` inside a `switch` — matches on strict equality or array
 * membership. `fall-through` continues to later cases.
 */
#[TemplateController(name: 'case', bindables: ['value', 'fallThrough' => ['mode' => 'oneTime', 'set' => [self::class, 'fallThroughCoercion']]])]
class CaseController
{
    public mixed $value = null;

    public bool $fallThrough = false;

    public ?Controller $view = null;
    private ?Controller $ctrl = null;

    public function __construct(
        public readonly ViewFactory $factory,
    ) {
    }

    public function getFallThrough(): bool
    {
        return $this->fallThrough;
    }

    public function setFallThrough(mixed $value): void
    {
        $this->fallThrough = self::fallThroughCoercion($value);
    }

    public static function fallThroughCoercion(mixed $value): bool
    {
        return $value === '' || (!!$value && $value !== 'false');
    }

    public function isMatch(mixed $value): bool
    {
        if (is_array($this->value)) {
            return in_array($value, $this->value, true);
        }
        return $this->value === $value;
    }

    /**
     * Create (hydrate + activate) this case's content view.
     */
    public function activateView(Controller $initiator, \Aurelia\Runtime\Scope $scope): void
    {
        if ($this->view === null) {
            $this->view = $this->factory->create($this->ctrl ?? $initiator, $scope);
        }
    }

    public function link(Controller $hydratingController, Controller $childController, \Dom\Node $target, mixed $instruction): void
    {
        $vm = self::findSwitch($hydratingController)?->viewModel;
        if (!$vm instanceof SwitchController) {
            throw RuntimeHtmlException::create(RuntimeHtmlError::SwitchInvalidUsage);
        }
        $this->ctrl = $childController;
        if ($this instanceof DefaultCaseController) {
            foreach ($vm->cases as $c) {
                if ($c instanceof DefaultCaseController) {
                    throw RuntimeHtmlException::create(RuntimeHtmlError::SwitchNoMultipleDefault);
                }
            }
        }
        $vm->cases[] = $this;
    }

    private static function findSwitch(Controller $ctrl): ?Controller
    {
        $c = $ctrl->parent;
        while ($c !== null) {
            if ($c->viewModel instanceof SwitchController) {
                return $c;
            }
            $c = $c->parent;
        }
        return null;
    }
}
