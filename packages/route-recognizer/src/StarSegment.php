<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/** @internal */
final class StarSegment
{
    /**
     * @param SegmentKind::Star|SegmentKind::Residue $kind
     */
    public function __construct(
        public readonly string $name,
        public readonly int $kind,
    ) {
    }

    /**
     * @template T
     * @param State<T> $state
     * @return State<T>
     */
    public function appendTo(State $state): State
    {
        return $state->append($this, '');
    }

    public function equals(object $b): bool
    {
        return $b instanceof self
            && $b->name === $this->name;
    }
}
