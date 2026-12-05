<?php

declare(strict_types=1);

namespace Aurelia\Validation;



enum ValidationError: int
{
    case MethodNotImplemented = 801;
    case NoRuleFound = 802;
    case UnableToParseAccessor = 803;
    case InvalidRuleExecutionResult = 804;
    case GroupRuleNoScope = 805;
    case ParentInMessage = 806;
}

final class ValidationException extends \RuntimeException
{
    public function __construct(
        public readonly ValidationError $errorKind,
        string $message,
    ) {
        parent::__construct("AUR{$errorKind->value}: {$message}", $errorKind->value);
    }

    public static function create(ValidationError $error, mixed ...$details): self
    {
        $detail = $details[0] ?? '';
        return new self($error, $detail === '' ? 'validation error' : (string) $detail);
    }
}
