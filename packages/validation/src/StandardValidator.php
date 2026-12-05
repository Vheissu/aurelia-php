<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Scope;

/**
 * Instruction for `StandardValidator::validate` — validate a whole
 * object, one property, explicit rules, and/or tagged rulesets.
 */
final class ValidateInstruction
{
    public function __construct(
        public readonly ?object $object = null,
        public readonly string|int|null $propertyName = null,
        /** @var iterable<PropertyRule>|null */
        public readonly ?iterable $rules = null,
        public readonly ?string $objectTag = null,
        public readonly ?string $propertyTag = null,
    ) {
    }
}

/**
 * Standard `IValidator`: resolves rules from the registrar (or explicit
 * list) and runs each `PropertyRule::validate`.
 */
final class StandardValidator
{
    /**
     * @return list<ValidationResult>
     */
    public function validate(ValidateInstruction $instruction): array
    {
        $object = $instruction->object;
        $propertyName = $instruction->propertyName;
        $propertyTag = $instruction->propertyTag;

        $rules = $instruction->rules
            ?? ($object !== null ? ValidationRulesRegistrar::get($object, $instruction->objectTag) : null)
            ?? [];

        $bc = ['$root' => $object];
        $scope = Scope::create($bc);

        if (!is_array($rules)) {
            $rules = iterator_to_array($rules, false);
        }
        $rules = array_values($rules);

        if ($propertyName !== null) {
            $rule = $this->findRule($rules, $propertyName);
            if ($rule === null && is_string($propertyName) && str_starts_with($propertyName, '[') && str_ends_with($propertyName, ']')) {
                // normalize [foo][bar] -> foo.bar
                $propertyName = substr(str_replace('][', '.', $propertyName), 1, -1);
                $rule = $this->findRule($rules, $propertyName);
            }
            return $rule?->validate($object, $propertyTag, $scope) ?? [];
        }

        $results = [];
        foreach ($rules as $rule) {
            array_push($results, ...$rule->validate($object, $propertyTag, $scope));
        }
        return $results;
    }

    /** @param list<PropertyRule> $rules */
    private function findRule(array $rules, string|int $propertyName): ?PropertyRule
    {
        foreach ($rules as $rule) {
            if ($rule->property->name === $propertyName) {
                return $rule;
            }
        }
        return null;
    }
}
