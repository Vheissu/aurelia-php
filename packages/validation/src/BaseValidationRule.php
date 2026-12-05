<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * Base validation rule. `execute` returns bool, or — for group rules — a
 * list of `array{property: Property, valid: bool}` entries.
 */
abstract class BaseValidationRule
{
    public ?string $tag = null;

    protected ?string $innerMessageKey;

    public ?string $explicitMessageKey = null;

    /** @var \Closure|null predicate replacing `canExecute` (TS `rule.canExecute = condition`) */
    public ?\Closure $whenCondition = null;

    public function __construct(?string $messageKey = null)
    {
        $this->innerMessageKey = $messageKey;
    }

    public function getMessageKey(): ?string
    {
        return $this->explicitMessageKey ?? $this->innerMessageKey;
    }

    public function setMessageKey(?string $key): void
    {
        $this->explicitMessageKey = $key;
    }

    public function canExecute(?object $object = null): bool
    {
        return $this->whenCondition === null || (bool) ($this->whenCondition)($object);
    }

    /** @return bool|list<array{property: Property, valid: bool}> */
    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        throw ValidationException::create(ValidationError::MethodNotImplemented, 'execute');
    }
}
