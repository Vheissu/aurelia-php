<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/** 'minItems' / 'maxItems' on countable values */
final class SizeRule extends BaseValidationRule
{
    public function __construct(
        public readonly int $count,
        public readonly bool $isMax,
    ) {
        parent::__construct($isMax ? 'maxItems' : 'minItems');
    }

    /** @return bool */
    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        if ($value === null) {
            return true;
        }
        $count = is_countable($value) ? count($value) : 0;
        return $this->isMax ? $count <= $this->count : $count >= $this->count;
    }
}
