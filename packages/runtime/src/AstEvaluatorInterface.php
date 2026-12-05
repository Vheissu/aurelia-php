<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

/**
 * An object that can influence Aurelia AST evaluation: strict mode, bound
 * functions, and the value-converter / binding-behavior hooks (the PHP
 * equivalent of the TS IAstEvaluator).
 */
interface AstEvaluatorInterface
{
    /** Whether the evaluator wants to evaluate in strict mode. */
    public function isStrict(): bool;

    /** Whether function-valued members should be returned bound to their instance. */
    public function isBoundFn(): bool;

    /**
     * Bind a behavior by the given name.
     *
     * @param list<mixed> $args
     */
    public function bindBehavior(string $name, Scope $scope, array $args): void;

    /** Unbind a behavior by the given name. */
    public function unbindBehavior(string $name, Scope $scope): void;

    /** Bind a converter by the given name. */
    public function bindConverter(string $name): void;

    /** Unbind a converter by the given name. */
    public function unbindConverter(string $name): void;

    /**
     * Use a converter to convert a value (`toView`/`fromView`).
     *
     * @param list<mixed> $args
     */
    public function useConverter(string $name, string $mode, mixed $value, array $args): mixed;
}
