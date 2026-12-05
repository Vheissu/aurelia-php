<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;


final class ValidationEvent
{
    /**
     * @param list<ValidationResultTarget> $addedResults
     * @param list<ValidationResultTarget> $removedResults
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $addedResults,
        public readonly array $removedResults,
    ) {
    }
}
