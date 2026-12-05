<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/**
 * @template T
 * @internal
 */
final class RecognizeResult
{
    /** @var list<Candidate<T>> */
    private array $candidates = [];

    public function isEmpty(): bool
    {
        return count($this->candidates) === 0;
    }

    /** @param State<T> $rootState */
    public function __construct(State $rootState)
    {
        $this->candidates = [new Candidate([''], [$rootState], [], $this)];
    }

    /**
     * @return Candidate<T>|null
     */
    public function getSolution(): ?Candidate
    {
        $candidates = [];
        foreach ($this->candidates as $candidate) {
            if ($candidate->head->endpoint !== null && $candidate->finalize()) {
                $candidates[] = $candidate;
            }
        }
        if (count($candidates) === 0) {
            return null;
        }

        usort($candidates, fn (Candidate $a, Candidate $b) => $a->compareTo($b));

        return $candidates[0];
    }

    /**
     * @param Candidate<T> $candidate
     */
    public function add(Candidate $candidate): void
    {
        $this->candidates[] = $candidate;
    }

    /**
     * @param Candidate<T> $candidate
     */
    public function remove(Candidate $candidate): void
    {
        $index = array_search($candidate, $this->candidates, true);
        if ($index !== false) {
            array_splice($this->candidates, (int) $index, 1);
        }
    }

    public function advance(string $ch): void
    {
        $candidates = $this->candidates;
        foreach ($candidates as $candidate) {
            $candidate->advance($ch);
        }
    }
}
