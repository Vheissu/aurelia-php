<?php

declare(strict_types=1);

namespace Aurelia\Validation;

/**
 * The result of validating an individual validation rule.
 */
final class ValidationResult
{
    private static int $nextId = 0;

    public readonly int $id;

    public function __construct(
        public readonly bool $valid,
        public readonly ?string $message,
        public readonly string|int|null $propertyName,
        public readonly ?object $object,
        public readonly ?BaseValidationRule $rule,
        public readonly ?PropertyRule $propertyRule,
        public readonly bool $isManual = false,
    ) {
        $this->id = self::$nextId++;
    }

    public function __toString(): string
    {
        return $this->valid ? 'Valid.' : (string) $this->message;
    }
}
