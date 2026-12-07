<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;

use Aurelia\RuntimeHtml\Binding\Binding;
use Aurelia\Validation\StandardValidator;
use Aurelia\Validation\ValidateInstruction;
use Aurelia\Validation\ValidationResult;

/**
 * Per-scope validation controller: tracks registered `& validate`
 * bindings and objects, runs the `StandardValidator`, collects results
 * and notifies subscribers (validation-errors / -container / presenter).
 *
 * In the synchronous SSR port, `validate()` is synchronous.
 */
final class ValidationController
{
    /** @var \SplObjectStorage<Binding, BindingInfo> */
    public readonly \SplObjectStorage $bindings;

    /** @var \SplObjectStorage<object, list<\Aurelia\Validation\PropertyRule>|null> */
    public readonly \SplObjectStorage $objects;

    /** @var list<ValidationResult> */
    public array $results = [];

    /** @var list<object> subscriber objects with handleValidationEvent(ValidationEvent) */
    private array $subscribers = [];

    public bool $validating = false;

    public function __construct(
        private readonly StandardValidator $validator = new StandardValidator(),
    ) {
        $this->bindings = new \SplObjectStorage();
        $this->objects = new \SplObjectStorage();
    }

    /** @return list<ValidationResult> failed results only */
    public function errors(): array
    {
        return array_values(array_filter($this->results, fn (ValidationResult $r) => !$r->valid));
    }

    /** @param list<\Aurelia\Validation\PropertyRule>|null $rules */
    public function addObject(object $object, ?array $rules = null): void
    {
        $this->objects[$object] = $rules;
    }

    public function removeObject(object $object): void
    {
        unset($this->objects[$object]);
        $this->reset(new ValidateInstruction(object: $object));
    }

    public function addError(string $message, object $object, ?string $propertyName = null): ValidationResult
    {
        $result = new ValidationResult(false, $message, $propertyName, $object, null, null, isManual: true);
        $this->processResultDelta('validate', [], [$result]);
        return $result;
    }

    public function removeError(ValidationResult $result): void
    {
        $this->processResultDelta('validate', [$result], []);
    }

    public function addSubscriber(object $subscriber): void
    {
        if (!in_array($subscriber, $this->subscribers, true)) {
            $this->subscribers[] = $subscriber;
        }
    }

    public function removeSubscriber(object $subscriber): void
    {
        $this->subscribers = array_values(array_filter(
            $this->subscribers,
            fn ($s) => $s !== $subscriber,
        ));
    }

    public function registerBinding(Binding $binding, BindingInfo $info): void
    {
        $this->bindings[$binding] = $info;
    }

    public function unregisterBinding(Binding $binding): void
    {
        unset($this->bindings[$binding]);
    }

    public function validate(?ValidateInstruction $instruction = null): ControllerValidateResult
    {
        $objectTag = $instruction?->objectTag;
        $instructions = [];
        $obj = $instruction?->object;
        if ($obj !== null) {
            $instructions[] = new ValidateInstruction(
                $obj,
                $instruction->propertyName,
                $instruction->rules ?? ($this->objects[$obj] ?? null),
                $objectTag,
                $instruction->propertyTag,
            );
        } else {
            foreach ($this->objects as $object) {
                $instructions[] = new ValidateInstruction($object, null, $this->objects[$object], $objectTag);
            }
            foreach ($this->bindings as $binding) {
                if (!$binding->isBound) {
                    continue;
                }
                $info = $this->bindings[$binding];
                $propertyInfo = ValidationPropertyInfo::get($binding, $info);
                if ($propertyInfo !== null && !isset($this->objects[$propertyInfo->object])) {
                    $instructions[] = new ValidateInstruction(
                        $propertyInfo->object,
                        $propertyInfo->propertyName,
                        $info->rules,
                        $objectTag,
                        $instruction?->propertyTag,
                    );
                }
            }
        }

        $this->validating = true;
        try {
            $newResults = [];
            foreach ($instructions as $ins) {
                foreach ($this->validator->validate($ins) as $result) {
                    // de-dupe (group rules produce identical results per property)
                    $exists = false;
                    foreach ($newResults as $r) {
                        if ($r->object === $result->object && $r->propertyName === $result->propertyName && $r->rule === $result->rule) {
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        $newResults[] = $result;
                    }
                }
            }
            $oldResults = $this->matchingResults($instruction);
            $this->processResultDelta('validate', $oldResults, $newResults);
            $valid = !array_any($newResults, fn (ValidationResult $r) => !$r->valid);
            return new ControllerValidateResult($valid, $newResults, $instruction);
        } finally {
            $this->validating = false;
        }
    }

    public function reset(?ValidateInstruction $instruction = null): void
    {
        $oldResults = $this->matchingResults($instruction);
        $this->processResultDelta('reset', $oldResults, []);
    }

    public function validateBinding(Binding $binding): void
    {
        if (!$binding->isBound) {
            return;
        }
        $info = $this->bindings[$binding] ?? null;
        if ($info === null) {
            return;
        }
        $propertyInfo = ValidationPropertyInfo::get($binding, $info);
        if ($propertyInfo === null) {
            return;
        }
        $this->validate(new ValidateInstruction($propertyInfo->object, $propertyInfo->propertyName, $info->rules));
    }

    /** @return list<ValidationResult> */
    private function matchingResults(?ValidateInstruction $instruction): array
    {
        if ($instruction === null) {
            return $this->results;
        }
        return array_values(array_filter($this->results, function (ValidationResult $r) use ($instruction) {
            if ($instruction->object !== null && $r->object !== $instruction->object) {
                return false;
            }
            if ($instruction->propertyName !== null && $r->propertyName !== $instruction->propertyName) {
                return false;
            }
            return true;
        }));
    }

    /**
     * @param list<ValidationResult> $oldResults
     * @param list<ValidationResult> $newResults
     */
    private function processResultDelta(string $kind, array $oldResults, array $newResults): void
    {
        $removed = array_udiff($oldResults, $newResults, fn ($a, $b) => $a->id <=> $b->id);
        $added = array_udiff($newResults, $oldResults, fn ($a, $b) => $a->id <=> $b->id);
        if ($removed === [] && $added === []) {
            return;
        }
        foreach ($removed as $r) {
            $i = array_search($r, $this->results, true);
            if ($i !== false) {
                array_splice($this->results, (int) $i, 1);
            }
        }
        array_push($this->results, ...$added);
        if ($this->subscribers === []) {
            return;
        }
        $mapTargets = function (array $results): array {
            $out = [];
            foreach ($results as $result) {
                $targets = [];
                foreach ($this->bindings as $binding) {
                    $info = $this->bindings[$binding];
                    $pi = ValidationPropertyInfo::get($binding, $info);
                    if ($pi !== null
                        && $pi->object === $result->object
                        && $pi->propertyName === $result->propertyName
                        && $info->target instanceof \Dom\Element) {
                        $targets[] = $info->target;
                    }
                }
                $out[] = new ValidationResultTarget($result, $targets);
            }
            return $out;
        };
        $event = new ValidationEvent($kind, $mapTargets($added), $mapTargets(array_values($removed)));
        foreach ($this->subscribers as $subscriber) {
            if (method_exists($subscriber, 'handleValidationEvent')) {
                $subscriber->handleValidationEvent($event);
            }
        }
    }
}
