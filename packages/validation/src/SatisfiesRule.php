<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * Ad-hoc rule created by `PropertyRule::satisfies` — wraps a
 * `(value, object) => bool` closure.
 */
final class SatisfiesRule extends BaseValidationRule
{
    private readonly \Closure $condition;

    public function __construct(\Closure $condition)
    {
        parent::__construct();
        $this->condition = $condition;
    }

    public function execute(mixed $value, ?object $object = null, ?Scope $scope = null): mixed
    {
        return ($this->condition)($value, $object);
    }
}
