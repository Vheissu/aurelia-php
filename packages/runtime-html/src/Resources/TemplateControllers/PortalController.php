<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;

/**
 * `portal` — renders its content into its render location, then relocates
 * it to `target` (CSS selector in the final document) at `position`
 * (beforeend|afterbegin|beforebegin|afterend). Missing target renders in
 * place unless `strict`.
 */
#[TemplateController(name: 'portal', defaultProperty: 'target', bindables: ['target', 'position', 'activated', 'activating', 'callbackContext', 'renderContext' => ['callback' => 'targetChanged'], 'strict', 'deactivated', 'deactivating'])]
final class PortalController
{
    public string $target = 'body';
    public string $position = 'beforeend';
    public bool $strict = false;
    public mixed $renderContext = null;

    /** @var callable|null */
    public mixed $activating = null;
    /** @var callable|null */
    public mixed $activated = null;
    /** @var callable|null */
    public mixed $deactivating = null;
    /** @var callable|null */
    public mixed $deactivated = null;
    public mixed $callbackContext = null;

    private ?Controller $view = null;
    private ?Controller $ctrl = null;

    public function __construct(
        public readonly ViewFactory $factory,
    ) {
    }

    public function link(Controller $hydratingController, Controller $childController, \Dom\Node $target, mixed $instruction): void
    {
        $this->ctrl = $childController;
    }

    public function attaching(Controller $initiator, ?Controller $parent): void
    {
        $scope = $initiator->scope;
        if ($scope === null) {
            return;
        }
        $this->invoke('activating');
        $this->view = $this->factory->create($this->ctrl ?? $initiator, $scope);
        $session = $initiator->session;
        if ($session !== null) {
            $session->deferPortal($this->view, $this->target === '' ? 'body' : $this->target, $this->position, $this->strict);
        }
        $this->invoke('activated');
    }

    private function invoke(string $name): void
    {
        $cb = $this->{$name} ?? null;
        if ($cb instanceof \Closure) {
            ($cb)();
        } elseif (is_string($cb) && $this->callbackContext !== null && method_exists($this->callbackContext, $cb)) {
            $this->callbackContext->{$cb}();
        }
    }
}
