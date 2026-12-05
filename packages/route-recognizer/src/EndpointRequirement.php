<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

/**
 * @template T
 * @internal
 */
final class EndpointRequirement
{
    /** @var Endpoint<T> */
    private readonly Endpoint $endpoint;

    /** @var array<string, array{0: ?string, 1: bool, 2: bool}> name => [value, isRequired, isFulfilled] */
    private array $parameters = [];

    /** @var list<array{0: string, 1: string, 2: bool}> [name, accumulated, isFulfilled] */
    private array $staticSegments = [];

    private string $path = '';

    /** @param State<T> $state */
    public function __construct(State $state)
    {
        if ($state->endpoint === null) {
            throw new \RuntimeException('Invalid state; endpoint is required.');
        }
        $endpoint = $this->endpoint = $state->endpoint;

        foreach ($endpoint->params as $param) {
            $this->parameters[$param->name] = [null, !$param->isOptional, false];
        }

        foreach (explode('/', $endpoint->route->path) as $part) {
            if ($part === '' || str_starts_with($part, ':') || str_starts_with($part, '*')) {
                continue;
            }
            $this->staticSegments[] = [$part, '', false];
        }
    }

    /**
     * @param State<T> $state
     * @param State<T>|null $previousState
     */
    public function consume(State $state, string $char, ?State $previousState): bool
    {
        $this->path = $char . $this->path;

        if ($state->isDynamic) {
            $segment = $state->segment;
            if (!$segment instanceof DynamicSegment && !$segment instanceof StarSegment) {
                throw new \RuntimeException('Invalid state; dynamic segment is required.');
            }
            $name = $segment->name;
            if (!isset($this->parameters[$name])) {
                // parent-path segments are consumed by a different
                // EndpointRequirement; reaching this is a bug (TS throws a
                // TypeError on the undefined lookup here)
                throw new \RuntimeException("Cannot consume parameter '{$name}': not defined on this endpoint");
            }
            $parameter = &$this->parameters[$name];
            if ($parameter[0] === null) {
                $parameter[0] = $char;
                if ($parameter[1]) {
                    $parameter[2] = true;
                }
            } else {
                $parameter[0] = $char . $parameter[0];
            }
            unset($parameter);

            // check the constraint when this state's segment is
            // constrained and the state is the last dynamic state in a
            // series of dynamic states
            $checkConstraint = $state->isConstrained
                && ($previousState === null || $previousState->segment !== $segment);
            if (!$checkConstraint) {
                return true;
            }

            return $state->satisfiesConstraint($this->parameters[$name][0] ?? '');
        }

        if (count($this->staticSegments) > 0 && $char !== '' && $char !== '/') {
            // last incomplete static segment
            for ($i = count($this->staticSegments) - 1; $i >= 0; --$i) {
                if (!$this->staticSegments[$i][2]) {
                    $segment = $state->segment;
                    if (!$segment instanceof StaticSegment) {
                        throw new \RuntimeException('Unexpected state');
                    }
                    $this->staticSegments[$i][1] = $char . $this->staticSegments[$i][1];
                    $this->staticSegments[$i][2] = $segment->caseSensitive
                        ? $this->staticSegments[$i][0] === $this->staticSegments[$i][1]
                        : strtolower($this->staticSegments[$i][0]) === strtolower($this->staticSegments[$i][1]);
                    return true;
                }
            }
            throw new \RuntimeException('Unexpected state');
        }
        return true;
    }

    public function isFulfilled(): bool
    {
        foreach ($this->parameters as [, $isRequired, $isFulfilled]) {
            if ($isRequired && !$isFulfilled) {
                return false;
            }
        }

        return count($this->staticSegments) === 0 || $this->staticSegments[0][2];
    }

    /**
     * @return RecognizedRoute<T>
     */
    public function toRecognizedRoute(): RecognizedRoute
    {
        $params = [];
        foreach ($this->parameters as $key => $parameter) {
            $params[$key] = $parameter[0];
        }
        return new RecognizedRoute($this->endpoint, $this->path, $params);
    }

    /** @param RecognizedRoute<T>|null $value */
    public function isDifferentRecognizedRoute(?RecognizedRoute $value): bool
    {
        return $this->isDifferentEndpoint($value?->endpoint);
    }

    /** @param Endpoint<T>|null $value */
    public function isDifferentEndpoint(?Endpoint $value): bool
    {
        return $value === null || $this->endpoint->route->handler !== $value->route->handler;
    }
}
