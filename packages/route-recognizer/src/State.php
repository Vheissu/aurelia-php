<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/**
 * A single node in the recognizer's state graph. Ports the TS `State`
 * class; the four TS state aliases (static/dynamic/star/separator) are
 * distinguished by `$segment` and the is* flags.
 *
 * @template T
 * @internal
 */
final class State
{
    /** @var list<State<T>>|null */
    public ?array $nextStates = null;

    public readonly bool $isSeparator;
    public readonly bool $isDynamic;
    public readonly bool $isOptional;
    public readonly int $length;
    public readonly bool $isConstrained;

    /** @var Endpoint<T>|null */
    public ?Endpoint $endpoint = null;

    /**
     * @param State<T>|null $prevState
     * @param StaticSegment|DynamicSegment|StarSegment|null $segment
     */
    public function __construct(
        public readonly ?State $prevState,
        public readonly StaticSegment|DynamicSegment|StarSegment|null $segment,
        public readonly string $value,
    ) {
        $prevLength = $prevState === null ? 0 : $prevState->length;
        if ($segment === null) {
            $this->length = $prevLength;
            $this->isSeparator = true;
            $this->isDynamic = false;
            $this->isOptional = false;
            $this->isConstrained = false;
        } else {
            $this->length = $prevLength + 1;
            $this->isSeparator = false;
            $this->isDynamic = $segment->kind !== SegmentKind::Static;
            $this->isOptional = $segment instanceof DynamicSegment && $segment->optional;
            $this->isConstrained = $segment instanceof DynamicSegment && $segment->isConstrained;
        }
    }

    /** @return State<T> */
    public function append(StaticSegment|DynamicSegment|StarSegment|null $segment, string $value): State
    {
        $state = null;
        if ($this->nextStates === null) {
            $this->nextStates = [];
        } elseif ($segment === null) {
            foreach ($this->nextStates as $s) {
                if ($s->value === $value) {
                    $state = $s;
                    break;
                }
            }
        } else {
            foreach ($this->nextStates as $s) {
                if ($s->segment !== null && $s->segment->equals($segment)) {
                    $state = $s;
                    break;
                }
            }
        }

        if ($state === null) {
            $this->nextStates[] = $state = new State($this, $segment, $value);
        }

        return $state;
    }

    /** @param Endpoint<T> $endpoint */
    public function setEndpoint(Endpoint $endpoint): void
    {
        if ($this->endpoint !== null) {
            throw new \RuntimeException(
                "Cannot add ambiguous route. The pattern '{$endpoint->route->path}' clashes with '{$this->endpoint->route->path}'",
            );
        }
        $this->endpoint = $endpoint;
        $prevState = $this->prevState;
        if ($this->isOptional && $prevState !== null) {
            $prevState->setEndpoint($endpoint);
            $prevPrevState = $prevState->prevState;
            if ($prevState->isSeparator && $prevPrevState !== null) {
                $prevPrevState->setEndpoint($endpoint);
            }
        }
    }

    public function isMatch(string $ch): bool
    {
        $segment = $this->segment;
        switch ($segment?->kind) {
            case SegmentKind::Dynamic:
                return !str_contains($this->value, $ch);
            case SegmentKind::Star:
            case SegmentKind::Residue:
                return true;
            default:
                // segment separators (slashes) are non-segments
                return str_contains($this->value, $ch);
        }
    }

    public function satisfiesConstraint(string $value): bool
    {
        $segment = $this->segment;
        return $this->isConstrained && $segment instanceof DynamicSegment
            ? $segment->satisfiesPattern($value)
            : true;
    }
}
