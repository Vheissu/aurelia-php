<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/**
 * @template T
 */
final class ConfigurableRoute
{
    /**
     * @param T $handler
     */
    public function __construct(
        public readonly string $path,
        public readonly bool $caseSensitive,
        public mixed $handler,
    ) {
    }
}
