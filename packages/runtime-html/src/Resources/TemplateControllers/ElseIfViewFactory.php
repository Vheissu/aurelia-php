<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * Wraps an Else's view factory: the nested `if` controller inside the
 * else's view adopts the elseFactory chain (else-if support). Mirrors
 * aurelia-core's ElseIfViewFactory.
 */
final class ElseIfViewFactory extends ViewFactory
{
    public ?ViewFactory $elseFactory = null;

    public static function wrap(ViewFactory $inner): self
    {
        return new self($inner->rendering, $inner->def, $inner->locationOwner, $inner->location, $inner->session);
    }

    public function create(Controller $parentController, Scope $scope): Controller
    {
        // Hydrate first so the nested `if` inside this else's view adopts the
        // chained elseFactory before its `binding` hook picks a branch —
        // mirrors aurelia-core's `_applyElseFactory` running before activate.
        $view = $this->rendering->hydrateSyntheticView($this->def, $parentController, $this->location, $this->session);
        foreach ($view->rowChildren as $child) {
            if ($child->viewModel instanceof IfController) {
                $child->viewModel->elseFactory = $this->elseFactory;
            }
        }
        $this->rendering->activateSyntheticViewRows($view, $scope);
        return $view;
    }
}
