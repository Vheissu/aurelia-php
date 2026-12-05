<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

/**
 * A binding scope: a linked list of (bindingContext, overrideContext) pairs.
 *
 * - bindingContext: the component/object the template binds against; an assoc
 *   array is treated like a JS object. It is stored by reference so that
 *   `=`/compound assignments write back to the caller's array.
 * - overrideContext: an assoc array of synthetic properties ($index, $first,
 *   etc.) checked before the bindingContext.
 */
final class Scope
{
    /** @var array<mixed>|object */
    public mixed $bindingContext;

    /** @var array<string, mixed> */
    public array $overrideContext;

    /**
     * @param array<mixed>|object $bindingContext
     * @param array<string, mixed> $overrideContext
     */
    private function __construct(
        public readonly ?Scope $parent,
        mixed &$bindingContext,
        array $overrideContext,
        public readonly bool $isBoundary,
    ) {
        $this->bindingContext = &$bindingContext;
        $this->overrideContext = $overrideContext;
    }

    /**
     * Resolve the context (overrideContext array or bindingContext) on which
     * `name` should be looked up, starting `ancestor` scopes up. Returns a
     * reference so assignment targets write through to the owning context.
     *
     * @return array<mixed>|object|null
     */
    public static function &getContext(Scope $scope, string $name, int $ancestor): mixed
    {
        $null = null;
        $overrideContext = $scope->overrideContext;
        $currentScope = $scope;

        if ($ancestor > 0) {
            // jump up the required number of ancestor contexts (eg $parent.$parent requires two jumps)
            while ($ancestor > 0) {
                $ancestor--;
                $currentScope = $currentScope->parent;
                if ($currentScope === null) {
                    return $null;
                }
            }

            $overrideContext = $currentScope->overrideContext;
            // benefit of doubt: dev used `$parent` so they know what they're targeting
            if (array_key_exists($name, $overrideContext)) {
                return $currentScope->overrideContext;
            }
            return $currentScope->bindingContext;
        }

        // walk the scope hierarchy until the first scope that has the property
        // in its contexts, or the closest boundary scope
        while (
            !$currentScope->isBoundary
            && !array_key_exists($name, $currentScope->overrideContext)
            && !Operators::memberExists($currentScope->bindingContext, $name)
        ) {
            $currentScope = $currentScope->parent;
            if ($currentScope === null) {
                break;
            }
        }

        if ($currentScope === null) {
            return $scope->bindingContext;
        }

        if (array_key_exists($name, $currentScope->overrideContext)) {
            return $currentScope->overrideContext;
        }
        return $currentScope->bindingContext;
    }

    /**
     * Create a new `Scope` backed by the provided binding context and an
     * optional override context.
     *
     * @param array<mixed>|object|null $bc
     * @param array<string, mixed>|null $oc
     * @param-out array<mixed>|object $bc
     */
    public static function create(mixed &$bc, ?array $oc = null, bool $isBoundary = false): Scope
    {
        if ($bc === null) {
            throw RuntimeException::create(RuntimeError::CreateScopeWithNullContext);
        }
        return new Scope(null, $bc, $oc ?? [], $isBoundary);
    }

    /**
     * @param array<mixed>|object $bc
     * @param array<string, mixed> $oc
     */
    public static function fromParent(?Scope $ps, mixed &$bc, array $oc = [], bool $isBoundary = false): Scope
    {
        if ($ps === null) {
            throw RuntimeException::create(RuntimeError::NullScope);
        }
        return new Scope($ps, $bc, $oc, $isBoundary);
    }
}
