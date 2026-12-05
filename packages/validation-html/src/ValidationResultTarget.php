<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;


use Aurelia\Validation\ValidationResult;

/**
 * A result paired with the elements it applies to — what subscribers
 * (validation-errors, validation-container, the presenter) receive.
 */
final class ValidationResultTarget
{
    public function __construct(
        public readonly ValidationResult $result,
        /** @var list<\Dom\Element> */
        public readonly array $targets,
    ) {
    }
}
