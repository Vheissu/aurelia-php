<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/**
 * @template T
 */
final class Endpoint
{
    /** @var Endpoint<T>|null */
    private ?Endpoint $residualEndpoint = null;

    /** @return Endpoint<T>|null */
    public function getResidualEndpoint(): ?Endpoint
    {
        return $this->residualEndpoint;
    }

    /** @internal
     * @param Endpoint<T>|null $endpoint
     */
    public function setResidualEndpoint(?Endpoint $endpoint): void
    {
        if ($this->residualEndpoint !== null) {
            throw new \RuntimeException('Residual endpoint is already set');
        }
        $this->residualEndpoint = $endpoint;
    }

    /**
     * @param ConfigurableRoute<T> $route
     * @param list<Parameter> $params
     */
    public function __construct(
        public readonly ConfigurableRoute $route,
        public readonly array $params,
    ) {
    }

    /** @param Endpoint<T>|null $other */
    public function equalsOrResidual(?Endpoint $other): bool
    {
        return ($other !== null && $this === $other) || $this->residualEndpoint === $other;
    }
}
