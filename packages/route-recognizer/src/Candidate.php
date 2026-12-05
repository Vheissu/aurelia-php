<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/**
 * @template T
 * @internal
 */
final class Candidate
{
    /** @var list<RecognizedRoute<T>> */
    public array $childRoutes = [];

    /** @var State<T> */
    public State $head;

    /** @var Endpoint<T>|null */
    public ?Endpoint $endpoint;

    /** @var array{0: list<RecognizedRoute<T>>, 1: State<T>}|null */
    private ?array $recognizedResult = null;
    private bool $isConstrained = false;
    private ?bool $satisfiesConstraints = null;

    /**
     * @param list<string> $chars
     * @param list<State<T>> $states
     * @param list<State<T>> $skippedStates dynamic (optional) states skipped
     * @param RecognizeResult<T> $result
     */
    public function __construct(
        public array $chars,
        public array $states,
        public array $skippedStates,
        /** @var RecognizeResult<T> */
        private readonly RecognizeResult $result,
    ) {
        $this->head = $states[count($states) - 1];
        $this->endpoint = $this->head->endpoint;
    }

    public function advance(string $ch): void
    {
        $stateToAdd = null;
        $matchCount = 0;
        $state = $this->states[count($this->states) - 1];

        $process = function (State $nextState, ?State $skippedState) use (&$matchCount, &$stateToAdd, $ch, $state, &$process): void {
            if ($nextState->isMatch($ch)) {
                if (++$matchCount === 1) {
                    $stateToAdd = $nextState;
                } else {
                    $this->result->add(new Candidate(
                        array_merge($this->chars, [$ch]),
                        array_merge($this->states, [$nextState]),
                        $skippedState === null ? $this->skippedStates : array_merge($this->skippedStates, [$skippedState]),
                        $this->result,
                    ));
                }
            }

            if ($state->segment === null && $nextState->isOptional && $nextState->nextStates !== null) {
                if (count($nextState->nextStates) > 1) {
                    throw new \RuntimeException(count($nextState->nextStates) . ' nextStates');
                }
                $separator = $nextState->nextStates[0];
                if (!$separator->isSeparator) {
                    throw new \RuntimeException('Not a separator');
                }
                if ($separator->nextStates !== null) {
                    foreach ($separator->nextStates as $next) {
                        $process($next, $nextState);
                    }
                }
            }
        };

        if ($state->isDynamic) {
            $process($state, null);
        }
        if ($state->nextStates !== null) {
            foreach ($state->nextStates as $nextState) {
                $process($nextState, null);
            }
        }

        if ($stateToAdd !== null) {
            $this->states[] = $this->head = $stateToAdd;
            $this->chars[] = $ch;
            $this->isConstrained = $this->isConstrained
                || ($stateToAdd->isDynamic
                    && $stateToAdd->segment instanceof DynamicSegment
                    && $stateToAdd->segment->isConstrained);
            if ($stateToAdd->endpoint !== null) {
                $this->endpoint = $stateToAdd->endpoint;
            }
        }

        if ($matchCount === 0) {
            $this->result->remove($this);
        }
    }

    /** @internal */
    public function finalize(): bool
    {
        $this->collectSkippedStates($this->skippedStates, $this->head);
        if (!$this->isConstrained) {
            return true;
        }
        $this->getRoutes();
        return $this->satisfiesConstraints ?? false;
    }

    /**
     * @param list<State<T>> $skippedStates
     * @param State<T> $state
     */
    private function collectSkippedStates(array &$skippedStates, State $state): void
    {
        $nextStates = $state->nextStates;
        if ($nextStates !== null) {
            if (count($nextStates) === 1 && $nextStates[0]->segment === null) {
                $this->collectSkippedStates($skippedStates, $nextStates[0]);
            } else {
                foreach ($nextStates as $nextState) {
                    if ($nextState->isOptional && $nextState->endpoint !== null) {
                        $skippedStates[] = $nextState;
                        if ($nextState->nextStates !== null) {
                            foreach ($nextState->nextStates as $next) {
                                $this->collectSkippedStates($skippedStates, $next);
                            }
                        }
                        break;
                    }
                }
            }
        }
    }

    /**
     * @return array{0: list<RecognizedRoute<T>>, 1: State}|null
     * @internal
     * @return array{0: list<RecognizedRoute<T>>, 1: State<T>}|null
     */
    public function getRoutes(): ?array
    {
        $result = $this->recognizedResult;
        if ($result !== null) {
            return $result;
        }

        $this->satisfiesConstraints = true;
        $routes = [];

        $currentEndpointRequirements = null;
        for ($i = count($this->states) - 1; $i >= 0; --$i) {
            $state = $this->states[$i];
            // create the parent route if the state has an endpoint, the
            // endpoint handler differs from the current one, and all its
            // requirements are fulfilled
            $createNewRoute = $state->endpoint !== null
                && ($currentEndpointRequirements === null
                    || ($currentEndpointRequirements->isDifferentEndpoint($state->endpoint)
                        && $currentEndpointRequirements->isFulfilled()));
            if ($createNewRoute) {
                if ($currentEndpointRequirements !== null) {
                    array_unshift($routes, $currentEndpointRequirements->toRecognizedRoute());
                }
                $currentEndpointRequirements = new EndpointRequirement($state);
            }

            if ($currentEndpointRequirements === null) {
                continue;
            }
            $this->satisfiesConstraints = $this->satisfiesConstraints
                && $currentEndpointRequirements->consume($state, $this->chars[$i], $this->states[$i - 1] ?? null);
        }

        if ($currentEndpointRequirements !== null && $currentEndpointRequirements->isDifferentRecognizedRoute($routes[0] ?? null)) {
            array_unshift($routes, $currentEndpointRequirements->toRecognizedRoute());
        }

        if (count($routes) > 1 && $routes[0]->path === '') {
            array_shift($routes);
        }

        if ($this->satisfiesConstraints) {
            $this->recognizedResult = $result = [$routes, $this->head];
        }
        return $result;
    }

    /**
     * Segment-by-segment candidate ordering (see aurelia-core for the
     * rationale — differs from v1's cumulative scoring).
     * @param Candidate<T> $b
     */
    public function compareTo(Candidate $b): int
    {
        $statesA = $this->states;
        $statesB = $b->states;

        $iB = 0;
        $ii = max(count($statesA), count($statesB));
        for ($iA = 0; $iA < $ii; ++$iA) {
            $stateA = $statesA[$iA] ?? null;
            if ($stateA === null) {
                return 1;
            }

            $stateB = $statesB[$iB] ?? null;
            if ($stateB === null) {
                return -1;
            }

            $segmentA = $stateA->segment;
            $segmentB = $stateB->segment;
            if ($segmentA === null) {
                if ($segmentB === null) {
                    ++$iB;
                    continue;
                }

                $stateA = $statesA[++$iA] ?? null;
                if ($stateA === null) {
                    return 1;
                }
                $segmentA = $stateA->segment;
            } elseif ($segmentB === null) {
                $stateB = $statesB[++$iB] ?? null;
                if ($stateB === null) {
                    return -1;
                }
                $segmentB = $stateB->segment;
            }

            if ($segmentA === null || $segmentB === null) {
                // consecutive separator states cannot occur; TS would
                // TypeError on the ->kind access here
                throw new \RuntimeException('Invalid candidate states');
            }

            if ($segmentA->kind < $segmentB->kind) {
                return 1;
            }
            if ($segmentA->kind > $segmentB->kind) {
                return -1;
            }

            ++$iB;
        }

        $skippedStatesA = $this->skippedStates;
        $skippedStatesB = $b->skippedStates;

        $skippedStatesALen = count($skippedStatesA);
        $skippedStatesBLen = count($skippedStatesB);

        if ($skippedStatesALen < $skippedStatesBLen) {
            return 1;
        }
        if ($skippedStatesALen > $skippedStatesBLen) {
            return -1;
        }

        for ($i = 0; $i < $skippedStatesALen; ++$i) {
            $skippedStateA = $skippedStatesA[$i];
            $skippedStateB = $skippedStatesB[$i];

            if ($skippedStateA->length < $skippedStateB->length) {
                return 1;
            }
            if ($skippedStateA->length > $skippedStateB->length) {
                return -1;
            }
        }

        // only possible with a single pattern with multiple consecutive
        // star segments
        return 0;
    }
}
