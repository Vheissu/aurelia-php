<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * Dynamic-message rule: a state function returns the current state; the
 * rule passes when it equals `validState` and the state selects the
 * message key.
 */
final class StateRule extends BaseValidationRule
{
    private ?string $stateMessageKey = null;

    /**
     * @param array<string, string> $messages state => default message
     */
    public function __construct(
        private readonly mixed $validState,
        private readonly \Closure $stateFunction,
        array $messages = [],
    ) {
        parent::__construct();
        ValidationRuleAliasMessage::setInstanceDefaults($this, $messages, false);
    }

    public function getMessageKey(): ?string
    {
        return $this->explicitMessageKey ?? $this->stateMessageKey;
    }

    /** @return bool */
    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        $state = ($this->stateFunction)($value, $object);
        $this->stateMessageKey = is_string($state) ? $state : null;
        return $state === $this->validState;
    }
}
