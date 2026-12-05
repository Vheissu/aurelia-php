<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

final class EqualsRule extends BaseValidationRule
{
    public function __construct(
        public readonly mixed $expectedValue,
    ) {
        parent::__construct('equals');
    }

    /** @return bool */
    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        return $value === null || $value === '' || $value === $this->expectedValue;
    }
}
