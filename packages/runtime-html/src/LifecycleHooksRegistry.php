<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\Kernel\Container;

/**
 * Collects `#[LifecycleHooks]` classes registered in the container and
 * produces per-controller hook instances.
 */
final class LifecycleHooksRegistry
{
    /** @var list<class-string|object> */
    private array $entries = [];

    /**
     * @param class-string|object $entry
     */
    public function add(string|object $entry): void
    {
        $this->entries[] = $entry;
    }

    /**
     * Instantiate hook providers for a controller.
     *
     * @return list<object>
     */
    public function createFor(Container $container): array
    {
        $out = [];
        foreach ($this->entries as $entry) {
            $out[] = is_string($entry) ? $container->invoke($entry) : $entry;
        }
        return $out;
    }
}
