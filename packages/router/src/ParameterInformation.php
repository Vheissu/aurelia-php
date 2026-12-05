<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\RouteRecognizer\RouteRecognizer;

/**
 * Per-node parameter info on `CurrentRoute::parameterInformation` —
 * port of the TS `ParameterInformation` class.
 */
final class ParameterInformation
{
    /**
     * @param array<int|string, string|null>|null $params
     * @param list<ParameterInformation> $children
     */
    private function __construct(
        public readonly ?RouteConfig $config,
        public readonly ?string $viewport,
        public readonly ?array $params,
        public readonly array $children,
    ) {
    }

    public static function create(RouteNode $node): self
    {
        $params = $node->params;
        unset($params[RouteRecognizer::RESIDUE]);
        $handler = $node->instruction?->recognizedRoute?->route->endpoint->route->handler;
        return new self(
            $handler instanceof RouteConfig ? $handler : null,
            $node->instruction?->viewport,
            $params,
            array_map(fn (RouteNode $c) => self::create($c), $node->children),
        );
    }
}
