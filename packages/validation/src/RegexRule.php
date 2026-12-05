<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * Passes if a non-empty string matches the pattern. Aliases: 'matches',
 * 'email' (via the email regex used by the fluent API).
 */
final class RegexRule extends BaseValidationRule
{
    public function __construct(
        public readonly string $pattern,
        string $messageKey = 'matches',
    ) {
        parent::__construct($messageKey);
    }

    /** @return bool */
    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        return $value === null
            || $value === ''
            || (is_string($value) && preg_match($this->pattern, $value) === 1);
    }
}
