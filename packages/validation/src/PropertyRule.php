<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * Fluent rule definition for one property (or the object itself). The
 * `$rules` list of lists forms the sequential rulesets split by `then()`.
 */
final class PropertyRule
{
    /** @var list<list<BaseValidationRule>> */
    public array $rulesets = [[]];

    public function __construct(
        public readonly ValidationRules $validationRules,
        public readonly ValidationMessageProvider $messageProvider,
        public Property $property,
    ) {
    }

    private function latestRule(): ?BaseValidationRule
    {
        $rules = $this->rulesets[count($this->rulesets) - 1];
        return $rules === [] ? null : $rules[count($rules) - 1];
    }

    public function addRule(BaseValidationRule $rule): static
    {
        $this->rulesets[count($this->rulesets) - 1][] = $rule;
        return $this;
    }

    /**
     * Validates the property value on `$object`.
     *
     * @return list<ValidationResult>
     */
    public function validate(?object $object = null, ?string $tag = null, ?Scope $scope = null): array
    {
        if ($scope === null) {
            $bc = ['$root' => $object];
            $scope = Scope::create($bc);
        }
        $expression = $this->property->expression;
        $value = $expression === null ? $object : Ast::evaluate($expression, $scope);

        $isValid = true;
        $results = [];

        foreach ($this->rulesets as $ruleset) {
            if (!$isValid) {
                break;
            }
            foreach ($ruleset as $rule) {
                if (!$rule->canExecute($object)) {
                    continue;
                }
                if ($tag !== null && $rule->tag !== $tag) {
                    continue;
                }
                $execResult = $rule->execute($value, $object, $scope);
                if ($execResult === true) {
                    $results[] = new ValidationResult(true, null, $this->property->name, $object, $rule, $this);
                } elseif ($execResult === false) {
                    $isValid = false;
                    $results[] = $this->invalidResult($rule, $this->property, $object, $value);
                } elseif (is_array($execResult)) {
                    foreach ($execResult as $entry) {
                        $valid = $entry['valid'];
                        $isValid = $isValid && $valid;
                        $prop = $entry['property'];
                        $results[] = $valid
                            ? new ValidationResult(true, null, $prop->name, $object, $rule, $this)
                            : $this->invalidResult($rule, $prop, $object, $value);
                    }
                } else {
                    throw ValidationException::create(
                        ValidationError::InvalidRuleExecutionResult,
                        var_export($execResult, true),
                    );
                }
            }
        }

        return $results;
    }

    private function invalidResult(BaseValidationRule $rule, Property $property, ?object $object, mixed $value): ValidationResult
    {
        $ctx = [
            '$displayName' => $this->messageProvider->getDisplayName($property->name, $property->displayName),
            '$propertyName' => $property->name,
            '$value' => $value,
            '$rule' => $rule,
            '$object' => $object,
            '$getDisplayName' => fn ($p, $d = null) => $this->messageProvider->getDisplayName($p, $d),
        ];
        $bc = $ctx;
        $messageScope = Scope::create($bc);
        $message = Ast::evaluate($this->messageProvider->getMessage($rule), $messageScope);
        return new ValidationResult(false, (string) $message, $property->name, $object, $rule, $this);
    }

    // ---- customization API

    /** Postpone subsequent rules until earlier rules pass. */
    public function then(): static
    {
        $this->rulesets[] = [];
        return $this;
    }

    public function withMessageKey(string $key): static
    {
        $latest = $this->latestRule() ?? throw ValidationException::create(ValidationError::NoRuleFound);
        $latest->setMessageKey($key);
        return $this;
    }

    public function withMessage(string $message): static
    {
        $latest = $this->latestRule() ?? throw ValidationException::create(ValidationError::NoRuleFound);
        $this->messageProvider->setMessage($latest, $message, explicit: true);
        return $this;
    }

    /** @param \Closure(object): bool $condition */
    public function when(\Closure $condition): static
    {
        $latest = $this->latestRule() ?? throw ValidationException::create(ValidationError::NoRuleFound);
        $latest->whenCondition = $condition;
        return $this;
    }

    public function tag(string $tag): static
    {
        $latest = $this->latestRule() ?? throw ValidationException::create(ValidationError::NoRuleFound);
        $latest->tag = $tag;
        return $this;
    }

    // ---- rule helpers

    public function displayName(string|\Closure $name): static
    {
        $this->property->displayName = $name;
        return $this;
    }

    public function satisfies(\Closure $condition): static
    {
        return $this->addRule(new SatisfiesRule($condition));
    }

    public function satisfiesRule(BaseValidationRule $rule): static
    {
        return $this->addRule($rule);
    }

    /** @param array<string, string> $messages */
    public function satisfiesState(mixed $validState, \Closure $stateFunction, array $messages): static
    {
        return $this->addRule(new StateRule($validState, $stateFunction, $messages));
    }

    public function required(): static
    {
        return $this->addRule(new RequiredRule());
    }

    public function matches(string $regex): static
    {
        return $this->addRule(new RegexRule($regex));
    }

    public function email(): static
    {
        $emailPattern = '/^[a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$/';
        return $this->addRule(new RegexRule($emailPattern, 'email'));
    }

    public function minLength(int $length): static
    {
        return $this->addRule(new LengthRule($length, false));
    }

    public function maxLength(int $length): static
    {
        return $this->addRule(new LengthRule($length, true));
    }

    public function minItems(int $count): static
    {
        return $this->addRule(new SizeRule($count, false));
    }

    public function maxItems(int $count): static
    {
        return $this->addRule(new SizeRule($count, true));
    }

    public function min(int|float $constraint): static
    {
        return $this->addRule(new RangeRule(true, $constraint));
    }

    public function max(int|float $constraint): static
    {
        return $this->addRule(new RangeRule(true, null, $constraint));
    }

    public function range(int|float $min, int|float $max): static
    {
        return $this->addRule(new RangeRule(true, $min, $max));
    }

    public function between(int|float $min, int|float $max): static
    {
        return $this->addRule(new RangeRule(false, $min, $max));
    }

    public function equals(mixed $expectedValue): static
    {
        return $this->addRule(new EqualsRule($expectedValue));
    }

    // ---- rule set navigation

    public function ensure(string $property): static
    {
        return $this->validationRules->ensure($property);
    }

    /**
     * @param list<string> $properties
     */
    public function ensureGroup(array $properties, \Closure $validationFunction): ValidationRules
    {
        return $this->validationRules->ensureGroup($properties, $validationFunction);
    }

    public function ensureObject(): static
    {
        return $this->validationRules->ensureObject();
    }

    /** @return list<PropertyRule> */
    public function rules(): array
    {
        return array_values(iterator_to_array($this->validationRules->rules));
    }

    public function on(object|string $target, ?string $tag = null): ValidationRules
    {
        return $this->validationRules->on($target, $tag);
    }
}
