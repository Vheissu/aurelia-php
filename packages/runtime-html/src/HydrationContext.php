<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Aurelia\TemplateCompiler\Instruction\Instruction;

/**
 * Resolvable inside component constructors during hydration (via the
 * controller's container). Carries the instruction that produced the
 * component, the render location, and the owning hydration context — the
 * pieces template controllers and `<au-slot>` need.
 */
final class HydrationContext
{
    public function __construct(
        public ?Controller $controller,
        public readonly ?Instruction $instruction,
        public readonly ?Dom\RenderLocation $location,
        public readonly ?HydrationContext $parent,
        public readonly ?ElementComponentDefinition $compiledDefinition = null,
        public readonly ?\Dom\Element $hostElement = null,
    ) {
    }

    /**
     * Compiled instruction rows for template targets that are DOM
     * descendants of the element carrying this context's component, in
     * document order.
     *
     * This is the descendant-instructions API: a custom attribute can, at
     * `binding`/`bound` time, enumerate the `.bind`/`${}`/TC instructions
     * compiled for descendants of its host element within the same
     * template and evaluate their expressions in its own scope
     * (`Ast::evaluate($instruction->from, $controller->scope, ...)`).
     * Descendants whose content compiled into nested component templates
     * (custom elements' own views, template-controller branches) are not
     * included — those rows belong to other views.
     *
     * Each entry is `[target, instructions]`: the target is the element or
     * render location the row applies to, and `instructions` is that row's
     * compiled instruction list from the owning definition.
     *
     * @return list<array{0: \Dom\Node|Dom\RenderLocation, 1: list<Instruction>}>
     */
    public function descendantTargets(): array
    {
        $host = $this->hostElement;
        $view = $this->controller?->view;
        if ($host === null || $view === null) {
            return [];
        }
        $out = [];
        foreach ($view->targetRows as [$target, $instructions]) {
            $node = $target instanceof \Dom\Node ? $target : $target->start;
            if ($node !== $host && $host->contains($node)) {
                $out[] = [$target, $instructions];
            }
        }
        return $out;
    }
}
