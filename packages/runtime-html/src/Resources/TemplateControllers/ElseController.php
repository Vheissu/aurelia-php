<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\Dom\RenderLocation;
use Aurelia\RuntimeHtml\RuntimeHtmlError;
use Aurelia\RuntimeHtml\RuntimeHtmlException;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\RuntimeHtml\ViewFactory;
use Aurelia\TemplateCompiler\Instruction\HydrateTemplateControllerInstruction;

/**
 * `else` — must be preceded by a sibling `if` (or `else`-if) template
 * controller. Links itself as the if's elseFactory.
 */
#[TemplateController(name: 'else', linkTarget: 'if')]
final class ElseController
{
    /** @internal */
    public ?ElseIfViewFactory $elseIfFactory = null;

    public function __construct(
        private readonly ViewFactory $factory,
    ) {
    }

    /**
     * Called during hydration while this controller is not yet appended to
     * the parent's children — `children[last]` is the previous TC.
     */
    public function link(Controller $hydratingController, Controller $childController, \Dom\Node $target, mixed $instruction): void
    {
        $children = $hydratingController->children;
        $prev = $children === [] ? null : $children[count($children) - 1];
        $prevVm = $prev?->viewModel;

        if ($prevVm instanceof IfController) {
            $chainTarget = $prevVm;
        } elseif ($prevVm instanceof ElseController && $prevVm->elseIfFactory !== null) {
            $chainTarget = $prevVm->elseIfFactory;
        } else {
            throw RuntimeHtmlException::create(RuntimeHtmlError::ElseWithoutIf);
        }

        $isLinked = $instruction instanceof HydrateTemplateControllerInstruction && $instruction->linked;
        if ($isLinked) {
            $chainTarget->elseFactory = $this->elseIfFactory ??= ElseIfViewFactory::wrap($this->factory);
        } else {
            $chainTarget->elseFactory = $this->factory;
        }
    }
}
