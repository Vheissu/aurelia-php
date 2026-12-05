<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;


final class PropertyInfo
{
    public function __construct(
        public readonly object $object,
        public readonly string $propertyName,
    ) {
    }
}
