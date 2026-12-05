<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/** 'min' / 'max' / 'range' (inclusive) / 'between' (exclusive) */
final class RangeRule extends BaseValidationRule
{
    public readonly float|int $min;
    public readonly float|int $max;

    public function __construct(
        public readonly bool $isInclusive,
        float|int|null $min = null,
        float|int|null $max = null,
    ) {
        parent::__construct(
            $min !== null && $max !== null
                ? ($isInclusive ? 'range' : 'between')
                : ($min !== null ? 'min' : 'max')
        );
        $this->min = $min ?? -INF;
        $this->max = $max ?? INF;
    }

    /** @return bool */
    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        if ($value === null) {
            return true;
        }
        if (!is_int($value) && !is_float($value)) {
            return false;
        }
        return $this->isInclusive
            ? $value >= $this->min && $value <= $this->max
            : $value > $this->min && $value < $this->max;
    }
}
