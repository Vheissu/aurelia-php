<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * Passes if the value is not null and — for strings — not empty/blank.
 */
final class RequiredRule extends BaseValidationRule
{
    public function __construct()
    {
        parent::__construct('required');
    }

    /** @return bool */
    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        return $value !== null
            && !(is_string($value) && !preg_match('/\S/', $value));
    }
}
