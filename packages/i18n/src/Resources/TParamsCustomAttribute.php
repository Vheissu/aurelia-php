<?php

declare(strict_types=1);

namespace Aurelia\I18n\Resources;

use Aurelia\RuntimeHtml\CustomAttribute;
use Aurelia\RuntimeHtml\HydrationContext;

/**
 * `t-params.bind` — supplies interpolation/plural params to the `t`
 * attribute on the same element.
 */
#[CustomAttribute(name: 't-params', bindables: ['tParams'], defaultProperty: 'tParams')]
final class TParamsCustomAttribute
{
    /** @var array<string, mixed> */
    public array $tParams = [];

    public function __construct(
        private readonly ?HydrationContext $hydrationContext = null,
    ) {
    }

    public function bound(): void
    {
        $host = $this->hydrationContext?->hostElement;
        if ($host !== null) {
            TParamsRegistry::set($host, $this->tParams);
        }
    }
}
