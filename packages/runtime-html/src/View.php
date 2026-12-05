<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * A view produced from a compiled definition: owns the cloned template
 * fragment, the marker->target map, and the instruction rows to apply.
 */
final class View
{
    /** @var \Dom\Node nodes owned by this view */
    public \Dom\Node $nodes;

    /**
     * Marker targets in document order, paired with their instruction row.
     * Each entry: [element|text|RenderLocation target, list<Instruction> row].
     *
     * @var list<array{0: \Dom\Node|Dom\RenderLocation, 1: list<\Aurelia\TemplateCompiler\Instruction\Instruction>}>
     */
    public array $targetRows = [];

    /**
     * @param list<array{0: \Dom\Node|Dom\RenderLocation, 1: list<\Aurelia\TemplateCompiler\Instruction\Instruction>}> $targetRows
     */
    /** @internal */
    public ?RenderSession $session = null;

    /**
     * [bindingsStart, bindingsEnd, childrenStart, childrenEnd] per row,
     * populated by hydrateViewRows and consumed by bindAndAttachViewRows.
     * @var list<array{0: int, 1: int, 2: int, 3: int}>
     * @internal
     */
    public array $rowSpans = [];

    /** @param list<array{\Dom\Node|Dom\RenderLocation, list<\Aurelia\TemplateCompiler\Instruction\Instruction>}> $targetRows */
    public function __construct(\Dom\Node $nodes, array $targetRows)
    {
        $this->nodes = $nodes;
        $this->targetRows = $targetRows;
    }
}
