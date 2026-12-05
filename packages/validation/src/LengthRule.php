<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/** 'minLength' / 'maxLength' */
final class LengthRule extends BaseValidationRule
{
    public function __construct(
        public readonly int $length,
        public readonly bool $isMax,
    ) {
        parent::__construct($isMax ? 'maxLength' : 'minLength');
    }

    /** @return bool */
    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        if ($value === null || $value === '') {
            return true;
        }
        $len = is_string($value) ? mb_strlen($value) : (is_countable($value) ? count($value) : 0);
        return $this->isMax ? $len <= $this->length : $len >= $this->length;
    }
}
