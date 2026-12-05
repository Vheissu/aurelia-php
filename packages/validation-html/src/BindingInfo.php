<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;


use Aurelia\Runtime\Scope;
use Aurelia\Validation\PropertyRule;

final class BindingInfo
{
    public ?PropertyInfo $propertyInfo = null;

    public function __construct(
        public readonly ?\Dom\Node $target,
        public readonly Scope $scope,
        /** @var list<PropertyRule>|null */
        public readonly ?array $rules = null,
    ) {
    }
}
