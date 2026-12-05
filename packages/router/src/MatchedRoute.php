<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\RouteRecognizer\RecognizedRoute;

/**
 * Wrapper pairing a RecognizedRoute with its residue — the PHP port of
 * the TS router's internal `$RecognizedRoute` class.
 */
final class MatchedRoute
{
    public ?string $residue;

    /**
     * @param RecognizedRoute<RouteConfig> $route
     */
    public function __construct(
        public readonly RecognizedRoute $route,
        ?string $residue,
    ) {
        $this->residue = is_string($residue) && str_starts_with($residue, '/')
            ? substr($residue, 1)
            : $residue;
    }
}
