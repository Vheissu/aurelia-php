<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\Runtime\Scope;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * Creates activated synthetic views from a compiled definition into a
 * render location. Resolved inside template controllers via the container
 * (mirrors aurelia-core's IViewFactory).
 */
class ViewFactory
{
    public string $name;

    public function __construct(
        protected readonly Rendering $rendering,
        protected ElementComponentDefinition $def,
        protected readonly ?Controller $locationOwner,
        protected readonly Dom\RenderLocation $location,
        protected readonly RenderSession $session,
    ) {
        $this->name = $def->name;
    }

    public function def(): ElementComponentDefinition
    {
        return $this->def;
    }

    public function setDef(ElementComponentDefinition $def): void
    {
        $this->def = $def;
    }

    public function create(Controller $parentController, Scope $scope): Controller
    {
        return $this->rendering->activateSyntheticView(
            $this->def,
            $parentController,
            $scope,
            $this->location,
            $this->session,
        );
    }

    /**
     * Hydrate the view (controllers registered, rows applied) without
     * binding — for `switch`/`promise` which link inner controllers at
     * hydration and activate later.
     */
    public function hydrate(Controller $parentController): Controller
    {
        return $this->rendering->hydrateSyntheticView(
            $this->def,
            $parentController,
            $this->location,
            $this->session,
        );
    }

    /**
     * Activate a view produced by hydrate().
     */
    public function activate(Controller $viewController, Scope $scope): void
    {
        $this->rendering->activateSyntheticViewRows($viewController, $scope);
    }
}
