<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/** @internal */
final class DynamicSegment
{
    public readonly int $kind;
    public readonly bool $isConstrained;

    public function __construct(
        public readonly string $name,
        public readonly bool $optional,
        public readonly ?string $pattern,
    ) {
        $this->kind = SegmentKind::Dynamic;
        $this->isConstrained = $pattern !== null;
    }

    /**
     * @template T
     * @param State<T> $state
     * @return State<T>
     */
    public function appendTo(State $state): State
    {
        return $state->append($this, '/');
    }

    public function equals(object $b): bool
    {
        return $b instanceof self
            && $b->optional === $this->optional
            && $b->name === $this->name;
    }

    public function satisfiesPattern(string $value): bool
    {
        if ($this->pattern === null) {
            return true;
        }
        return preg_match('~' . str_replace('~', '\\~', $this->pattern) . '~', $value) === 1;
    }
}
