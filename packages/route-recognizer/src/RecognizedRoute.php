<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/**
 * @template T
 */
final class RecognizedRoute
{
    /** @var array<string, string|null> */
    public readonly array $params;
    public readonly string $path;

    private ?string $firstNonEmptyPath = null;

    /**
     * @param Endpoint<T> $endpoint
     * @param array<string, string|null> $params
     */
    public function __construct(
        public readonly Endpoint $endpoint,
        string $path,
        array $params,
    ) {
        $p = [];
        foreach ($params as $key => $value) {
            // the residue value is handled specially to get the possible
            // child routes — passed back to the router as-is
            $p[$key] = $value !== null && $key !== RouteRecognizer::RESIDUE ? rawurldecode($value) : $value;
        }
        $this->params = $p;

        $residue = $p[RouteRecognizer::RESIDUE] ?? null;
        if ($residue !== null && strlen($residue) > 0 && str_ends_with($path, $residue)) {
            $path = substr($path, 0, -strlen($residue));
        }
        if (str_starts_with($path, '/')) {
            $path = substr($path, 1);
        }
        if (str_ends_with($path, '/')) {
            $path = substr($path, 0, -1);
        }
        $this->path = $path;
    }

    /** @internal */
    public function getFirstNonEmptyPath(): string
    {
        $path = $this->firstNonEmptyPath;
        if ($path !== null) {
            return $path;
        }
        $path = $this->path;
        if ($path !== '') {
            return $this->firstNonEmptyPath = $path;
        }

        $handler = $this->endpoint->route->handler;
        $path = null;
        $handlerPath = is_object($handler) ? (get_object_vars($handler)['path'] ?? null) : null;
        if (is_array($handlerPath)) {
            foreach ($handlerPath as $p) {
                if (is_string($p) && $p !== '') {
                    $path = $p;
                    break;
                }
            }
        }
        if ($path !== null) {
            return $this->firstNonEmptyPath = $path;
        }
        throw new \RuntimeException('No non-empty path found');
    }
}
