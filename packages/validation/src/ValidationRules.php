<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;

/**
 * Fluent ruleset builder. `ensure()` targets a property, `on()` binds the
 * built rules to a class or object for `StandardValidator` discovery.
 */
final class ValidationRules
{
    /**
     * The built rules — an ArrayObject so it keeps identity (like the JS
     * array) when shared with the registrar via `on()`.
     *
     * @var \ArrayObject<int, PropertyRule>
     */
    public \ArrayObject $rules;

    /** @var list<object|string> */
    private array $targets = [];

    public function __construct(
        private readonly ExpressionParser $parser = new ExpressionParser(),
        private readonly ValidationMessageProvider $messageProvider = new ValidationMessageProvider(),
    ) {
        $this->rules = new \ArrayObject();
    }

    public function ensure(string $property): PropertyRule
    {
        [$name, $expression] = $this->parsePropertyName($property);
        foreach ($this->rules as $rule) {
            if ($rule->property->name === $name) {
                return $rule;
            }
        }
        $rule = new PropertyRule($this, $this->messageProvider, new Property($expression, $name));
        $this->rules->append($rule);
        return $rule;
    }

    /**
     * @param list<string> $properties
     */
    public function ensureGroup(array $properties, \Closure $validationFunction): static
    {
        if ($properties === []) {
            return $this;
        }
        $ruleProperties = [];
        $rules = [];
        foreach ($properties as $property) {
            [$name, $expression] = $this->parsePropertyName($property);
            $rule = null;
            foreach ($this->rules as $r) {
                if ($r->property->name === $name) {
                    $rule = $r;
                    break;
                }
            }
            if ($rule === null) {
                $ruleProperty = new Property($expression, $name);
                $rule = new PropertyRule($this, $this->messageProvider, $ruleProperty);
                $this->rules->append($rule);
            } else {
                $ruleProperty = $rule->property;
            }
            $ruleProperties[] = $ruleProperty;
            $rules[] = $rule;
        }
        $groupRule = new GroupRule($ruleProperties, $validationFunction);
        foreach ($rules as $rule) {
            $rule->addRule($groupRule);
        }
        return $this;
    }

    public function ensureObject(): PropertyRule
    {
        $rule = new PropertyRule($this, $this->messageProvider, new Property());
        $this->rules->append($rule);
        return $rule;
    }

    /**
     * Binds this ruleset to a class (name) or object so the validator can
     * discover it; returns a ruleset view over the stored rules.
     */
    public function on(object|string $target, ?string $tag = null): static
    {
        $existing = ValidationRulesRegistrar::get($target, $tag);
        if ($existing !== $this->rules) {
            $this->rules = $existing ?? new \ArrayObject();
        }
        ValidationRulesRegistrar::set($target, $this->rules, $tag);
        $this->targets[] = $target;
        return $this;
    }

    public function off(object|string|null $target = null, ?string $tag = null): void
    {
        $targets = $target !== null ? [$target] : $this->targets;
        foreach ($targets as $t) {
            ValidationRulesRegistrar::unset($t, $tag);
        }
        if ($target === null) {
            $this->targets = [];
        }
    }

    /**
     * @return array{string, \Aurelia\ExpressionParser\Ast\Expression}
     */
    private function parsePropertyName(string $property): array
    {
        if ($property === '') {
            throw ValidationException::create(ValidationError::UnableToParseAccessor, $property);
        }
        $expr = $this->parser->parse('$root.' . $property, ExpressionType::IsProperty)
            ?? throw ValidationException::create(ValidationError::UnableToParseAccessor, $property);
        return [$property, $expr];
    }
}
