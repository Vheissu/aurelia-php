<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;


use Aurelia\Validation\ValidateInstruction;
use Aurelia\Validation\ValidationResult;

final class ControllerValidateResult
{
    public function __construct(
        public readonly bool $valid,
        /** @var list<ValidationResult> */
        public readonly array $results,
        public readonly ?ValidateInstruction $instruction = null,
    ) {
    }
}
