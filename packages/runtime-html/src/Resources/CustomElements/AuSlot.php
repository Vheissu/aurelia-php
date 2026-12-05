<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\CustomElements;

use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\HydrationContext;
use Aurelia\RuntimeHtml\Rendering;
use Aurelia\RuntimeHtml\VmKind;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Aurelia\TemplateCompiler\Instruction\HydrateElementInstruction;

/**
 * `<au-slot>` — a containerless projection point inside a custom
 * element's template. Renders the consumer's `au-slot`-named content
 * (projection) with `$host` bound, or its own children as `default`
 * fallback.
 */
#[CustomElement(name: 'au-slot', containerless: true, bindables: ['expose', 'slotchange'], processContent: 'processContent')]
final class AuSlot
{
    public mixed $expose = null;

    /** @var callable|null */
    public mixed $slotchange = null;

    public string $name = 'default';

    /** @internal */
    private ?ElementComponentDefinition $def = null;
    /** @internal */
    private bool $hasProjection = false;
    /** @internal */
    private ?Scope $parentScope = null;
    /** @internal */
    private ?Scope $outerScope = null;

    /** @phpstan-ignore property.onlyWritten */
    private ?Controller $view = null;

    /**
     * Removes nested `[au-slot]`-marked children and records the slot name
     * in the instruction metadata.
     */
    /** @param array<string, mixed> $data */
    public static function processContent(\Dom\Element $el, array &$data): bool
    {
        $data['name'] = $el->getAttribute('name') ?? 'default';
        $node = $el->firstChild;
        while ($node !== null) {
            $next = $node->nextSibling;
            if ($node instanceof \Dom\Element && $node->hasAttribute('au-slot')) {
                $el->removeChild($node);
            }
            $node = $next;
        }
        return true;
    }

    public function __construct(
        HydrationContext $hdrContext,
        \Aurelia\RuntimeHtml\Dom\RenderLocation $location,
        Rendering $rendering,
        private readonly Controller $controller,
    ) {
        $instruction = $hdrContext->instruction;
        $slotName = 'default';
        if ($instruction instanceof HydrateElementInstruction) {
            $slotName = $instruction->data['name'] ?? 'default';
        }
        $this->name = $slotName;

        // fallback = the au-slot's own children (compiled as its own
        // instruction's 'default' projection)
        $fallback = $instruction instanceof HydrateElementInstruction
            ? ($instruction->projections['default'] ?? null)
            : null;

        // projection = content for this slot on the enclosing CE's
        // hydrate instruction (walk the hydration-context chain)
        $projection = null;
        $hc = $hdrContext->parent;
        while ($hc !== null) {
            if ($hc->instruction instanceof HydrateElementInstruction) {
                $projection = $hc->instruction->projections[$slotName] ?? null;
                break;
            }
            $hc = $hc->parent;
        }

        $this->hasProjection = $projection !== null;
        $this->def = $projection ?? $fallback;
        $this->rendering = $rendering;
        $this->location = $location;
    }

    /** @internal */
    private Rendering $rendering;
    /** @internal */
    private \Aurelia\RuntimeHtml\Dom\RenderLocation $location;

    public function binding(Controller $initiator, ?Controller $parent): void
    {
        $this->parentScope = $parent->scope ?? $initiator->scope;

        // find the real host for slotted content: if this au-slot was
        // created inside another au-slot's synthetic view, walk two
        // controller levels
        $p = $parent;
        while ($p !== null && $p->kind === VmKind::SyntheticView && $p->parent?->viewModel instanceof AuSlot) {
            $p = $p->parent->parent;
        }
        $host = $p?->scope?->bindingContext;

        if ($this->hasProjection) {
            $outerScope = $this->controller->parent?->scope->parent ?? $this->controller->parent?->scope;
            if ($outerScope !== null) {
                $bc = $outerScope->bindingContext;
                $oc = ['$host' => $this->expose ?? $host];
                $this->outerScope = Scope::fromParent($outerScope, $bc, $oc);
            }
        }
    }

    public function attaching(Controller $initiator, ?Controller $parent): void
    {
        if ($this->def === null || $this->def->template === null) {
            return;
        }
        $scope = $this->hasProjection
            ? ($this->outerScope ?? $this->parentScope)
            : $this->parentScope;
        if ($scope === null) {
            return;
        }
        $session = $initiator->session;
        if ($session === null) {
            return;
        }
        $this->view = $this->rendering->activateSyntheticView(
            $this->def,
            $initiator,
            $scope,
            $this->location,
            $session,
        );
    }
}
