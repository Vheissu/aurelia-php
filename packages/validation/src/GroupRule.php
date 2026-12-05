<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * Validates several properties together: the group function receives the
 * property values in order and returns `true`, or `['property' => name,
 * 'message' => key]` marking the invalid property.
 */
final class GroupRule extends BaseValidationRule
{
    private ?string $groupMessageKey = null;

    /**
     * @param list<Property> $properties
     */
    public function __construct(
        private readonly array $properties,
        private readonly \Closure $groupFunction,
    ) {
        parent::__construct();
    }

    public function getMessageKey(): ?string
    {
        return $this->explicitMessageKey ?? $this->groupMessageKey;
    }

    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        if ($scope === null) {
            throw ValidationException::create(ValidationError::GroupRuleNoScope);
        }
        $properties = $this->properties;
        if ($properties === []) {
            return true;
        }
        $values = [];
        foreach ($properties as $property) {
            $expr = $property->expression;
            $values[] = $expr === null ? null : Ast::evaluate($expr, $scope);
        }
        $result = ($this->groupFunction)(...$values);
        if (is_bool($result)) {
            return array_map(
                fn (Property $p) => ['property' => $p, 'valid' => $result],
                $properties,
            );
        }
        $propertyName = $result['property'] ?? null;
        if ($propertyName === null) {
            throw ValidationException::create(ValidationError::InvalidRuleExecutionResult, 'The property name is missing.');
        }
        $found = false;
        $results = [];
        foreach ($properties as $property) {
            $valid = true;
            if (!$found && $property->name === $propertyName) {
                $found = true;
                $valid = false;
            }
            $results[] = ['property' => $property, 'valid' => $valid];
        }
        if (!$found) {
            throw ValidationException::create(
                ValidationError::InvalidRuleExecutionResult,
                "The property '{$propertyName}' is not found in the group rule properties",
            );
        }
        $message = $result['message'] ?? null;
        if (is_string($message)) {
            $this->groupMessageKey = $message;
            ValidationRuleAliasMessage::setInstanceDefaults($this, [$message => $message], true);
        }
        return $results;
    }
}
