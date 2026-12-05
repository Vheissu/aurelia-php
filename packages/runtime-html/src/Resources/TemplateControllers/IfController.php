<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\HydrationContext;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * `if.bind` — renders its view (or a linked else's view) based on the
 * bound value. `cache` (default true) controls branch-view reuse.
 */
#[TemplateController(name: 'if', bindables: ['value', 'cache' => ['set' => [self::class, 'setCacheCoercion']]])]
final class IfController
{
    public mixed $value = false;

    public bool $cache = true;

    public ?Controller $ifView = null;
    public ?Controller $elseView = null;
    public ?ViewFactory $elseFactory = null;

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly Controller $controller,
    ) {
    }

    public static function setCacheCoercion(mixed $value): bool
    {
        return $value === '' || (!!$value && $value !== 'false');
    }

    public function binding(Controller $initiator, ?Controller $parent): void
    {
        $view = $this->value ? $this->ifView() : $this->elseView();
    }

    private function ifView(): ?Controller
    {
        if ($this->ifView === null && $this->factory->def()->template !== null) {
            $scope = $this->controller->scope;
            if ($scope === null) {
                return null;
            }
            $this->ifView = $this->factory->create($this->controller, $scope);
        }
        return $this->ifView;
    }

    private function elseView(): ?Controller
    {
        if ($this->elseFactory === null) {
            return null;
        }
        if ($this->elseView === null) {
            $scope = $this->controller->scope;
            if ($scope === null) {
                return null;
            }
            $this->elseView = $this->elseFactory->create($this->controller, $scope);
        }
        return $this->elseView;
    }
}
