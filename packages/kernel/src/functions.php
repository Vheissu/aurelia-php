<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * Retrieve the resolved value of a key (or values of a list of keys) from the
 * currently active container — i.e. usable inside constructors while the
 * container is constructing the instance.
 *
 * Calling this without an active container throws.
 */
function resolve(mixed ...$keys): mixed
{
    $container = Container::$currentContainer;
    if ($container === null) {
        throw KernelException::create(KernelError::NoActiveContainerForResolve, implode(',', array_map('strval', $keys)));
    }
    return count($keys) === 1
        ? $container->get($keys[0])
        : array_map(static fn (mixed $key): mixed => $container->get($key), $keys);
}

/**
 * kebabCase matching kernel/src/functions.ts (wraps Str::kebabCase).
 */
function kebabCase(string $input): string
{
    return Str::kebabCase($input);
}

/**
 * camelCase matching kernel/src/functions.ts (wraps Str::camelCase).
 */
function camelCase(string $input): string
{
    return Str::camelCase($input);
}

/**
 * pascalCase matching kernel/src/functions.ts (wraps Str::pascalCase).
 */
function pascalCase(string $input): string
{
    return Str::pascalCase($input);
}
