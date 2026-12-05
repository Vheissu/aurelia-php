<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/** @internal */
final class StaticSegment
{
    public readonly int $kind;

    public function __construct(
        public readonly string $value,
        public readonly bool $caseSensitive,
    ) {
        $this->kind = SegmentKind::Static;
    }

    /**
     * @template T
     * @param State<T> $state
     * @return State<T>
     */
    public function appendTo(State $state): State
    {
        $value = $this->value;
        $length = strlen($value);

        if ($this->caseSensitive) {
            for ($i = 0; $i < $length; ++$i) {
                $state = $state->append($this, $value[$i]);
            }
        } else {
            for ($i = 0; $i < $length; ++$i) {
                $ch = $value[$i];
                $state = $state->append($this, strtoupper($ch) . strtolower($ch));
            }
        }

        return $state;
    }

    public function equals(object $b): bool
    {
        return $b instanceof self
            && $b->caseSensitive === $this->caseSensitive
            && $b->value === $this->value;
    }
}
