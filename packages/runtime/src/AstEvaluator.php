<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

/**
 * The default AST evaluator: non-strict, hooks resolved through a
 * ResourceLookupInterface. Bindings implement this interface themselves
 * (TS does the same with their own evaluator mixin).
 */
class AstEvaluator implements AstEvaluatorInterface
{
    public bool $strict = false;
    public bool $boundFn = false;

    /** @var array<string, array{0: object|array<string, mixed>, 1: Scope, 2: list<mixed>}> */
    private array $boundBehaviors = [];

    public function __construct(
        private readonly ?ResourceLookupInterface $resources = null,
    ) {
    }

    public function isStrict(): bool
    {
        return $this->strict;
    }

    public function isBoundFn(): bool
    {
        return $this->boundFn;
    }

    /** @param list<mixed> $args */
    public function bindBehavior(string $name, Scope $scope, array $args): void
    {
        $behavior = $this->resources?->bindingBehavior($name);
        if ($behavior === null) {
            throw RuntimeException::create(RuntimeError::AstBehaviorNotFound, $name);
        }
        if (array_key_exists($name, $this->boundBehaviors)) {
            throw RuntimeException::create(RuntimeError::AstBehaviorDuplicated, $name);
        }
        $this->boundBehaviors[$name] = [$behavior, $scope, $args];
        if (is_object($behavior) && method_exists($behavior, 'bind')) {
            $behavior->bind($scope, $this, ...$args);
        }
    }

    public function unbindBehavior(string $name, Scope $scope): void
    {
        $bound = $this->boundBehaviors[$name] ?? null;
        if ($bound === null) {
            return;
        }
        unset($this->boundBehaviors[$name]);
        [$behavior] = $bound;
        if (is_object($behavior) && method_exists($behavior, 'unbind')) {
            $behavior->unbind($scope, $this);
        }
    }

    public function bindConverter(string $name): void
    {
    }

    public function unbindConverter(string $name): void
    {
    }

    /** @param list<mixed> $args */
    public function useConverter(string $name, string $mode, mixed $value, array $args): mixed
    {
        $converter = $this->resources?->valueConverter($name);
        if ($converter === null) {
            throw RuntimeException::create(RuntimeError::AstConverterNotFound, $name);
        }
        if (is_array($converter)) {
            $method = $converter[$mode] ?? null;
            if ($method instanceof \Closure) {
                return $method($value, ...$args);
            }
            throw RuntimeException::create(RuntimeError::AstConverterNotFound, $name);
        }
        if (!method_exists($converter, $mode)) {
            throw RuntimeException::create(RuntimeError::AstConverterNotFound, $name);
        }
        return $converter->$mode($value, ...$args);
    }
}
