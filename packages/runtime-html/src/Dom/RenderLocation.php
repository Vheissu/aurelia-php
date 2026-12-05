<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Dom;

/**
 * A pair of `<!--au-start--><!--au-end-->` comments delimiting where a
 * template controller's content is rendered. The pair is removed once the
 * location is filled.
 */
final class RenderLocation
{
    public function __construct(
        public \Dom\Node $start,
        public \Dom\Node $end,
    ) {
    }

    public static function forMarker(\Dom\Comment $marker): ?self
    {
        $start = $marker->nextSibling;
        if (!$start instanceof \Dom\Comment || $start->textContent !== 'au-start') {
            return null;
        }
        $end = $start->nextSibling;
        if (!$end instanceof \Dom\Comment || $end->textContent !== 'au-end') {
            return null;
        }
        return new self($start, $end);
    }

    /**
     * Insert a node (or all children of a fragment) at this location.
     */
    public function insert(\Dom\Node $node): void
    {
        $parent = $this->end->parentNode;
        if ($parent === null) {
            return;
        }
        if ($node instanceof \Dom\DocumentFragment || $node->nodeType === 11) {
            while (($child = $node->firstChild) !== null) {
                $parent->insertBefore($child, $this->end);
            }
            return;
        }
        $parent->insertBefore($node, $this->end);
    }

    /**
     * Remove the location markers from the DOM.
     */
    public function removeMarkers(): void
    {
        $this->start->parentNode?->removeChild($this->start);
        $this->end->parentNode?->removeChild($this->end);
    }

    public function parentNode(): ?\Dom\Node
    {
        return $this->end->parentNode;
    }
}
