<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

/**
 * Resolves value converter and binding behavior resources by name.
 * runtime-html will plug its resource registry (container lookups) in here;
 * the runtime package only requires this minimal contract.
 */
interface ResourceLookupInterface
{
    /**
     * @return object|array<string, mixed>|null A converter instance (with toView/fromView
     *   methods or an array with 'toView'/'fromView' callables), or null.
     */
    public function valueConverter(string $name): object|array|null;

    /**
     * @return object|array<string, mixed>|null A behavior instance (with optional
     *   bind/unbind methods), or null.
     */
    public function bindingBehavior(string $name): object|array|null;
}
