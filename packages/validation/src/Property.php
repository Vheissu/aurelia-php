<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\ExpressionParser\Ast\Expression;

/**
 * A validated property: parsed accessor expression, property name and an
 * optional display name (string or zero-arg closure).
 */
final class Property
{
    public function __construct(
        public ?Expression $expression = null,
        public string|int|null $name = null,
        public string|\Closure|null $displayName = null,
    ) {
    }
}
