<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

/**
 * PHP-semantics helpers for the AST evaluator: truthiness, the `+`
 * operator, text stringification, member access and invocation.
 * Expressions follow PHP rules — no JavaScript coercion layer exists.
 */
final class Operators
{
    /**
     * PHP `(bool)` truthiness: `[]`, `"0"`, `""`, `0`, `0.0` and `null`
     * are falsy. Used by `if`, `show`, `!`, ternary, `&&`, `||`, `?:`
     * and `.class`.
     */
    public static function truthy(mixed $value): bool
    {
        // NAN is truthy like any non-zero float, but PHP 8.5 warns on the cast
        return (is_float($value) && is_nan($value)) || (bool) $value;
    }

    /**
     * Text stringification for interpolation and attribute values.
     *
     * PHP string cast: null -> '', true -> '1', false -> '', floats per
     * PHP ('0.1 + 0.2' -> '0.3'), Stringable -> string, BackedEnum ->
     * value, UnitEnum -> name. DateTimeInterface, arrays and other
     * objects cannot be stringified and raise a clear error.
     */
    /**
     * Source text of the expression currently being evaluated/written —
     * used to give runtime errors real context instead of a placeholder.
     */
    private static ?string $activeSource = null;

    /**
     * Run $fn with $source recorded as the active expression source.
     * Restores the previous value on return or throw.
     *
     * @template T
     * @param \Closure(): T $fn
     * @return T
     */
    public static function withSource(?string $source, \Closure $fn): mixed
    {
        if ($source === null || $source === self::$activeSource) {
            return $fn();
        }
        $prev = self::$activeSource;
        self::$activeSource = $source;
        try {
            return $fn();
        } catch (RuntimeException $e) {
            if (!str_contains($e->getMessage(), '"' . $source . '"')) {
                throw new RuntimeException(
                    $e->errorCode,
                    substr($e->getMessage(), strlen(sprintf('AUR%04d: ', $e->errorCode->value)))
                        . ' in "' . $source . '"',
                );
            }
            throw $e;
        } finally {
            self::$activeSource = $prev;
        }
    }

    public static function stringify(mixed $value, ?string $expression = null): string
    {
        $expression ??= self::$activeSource ?? 'expression';
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '',
            is_int($value), is_float($value) => (string) $value,
            is_string($value) => $value,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \DateTimeInterface => throw RuntimeException::create(
                RuntimeError::AstNotStringable,
                get_debug_type($value),
                $expression,
                'use the |date converter to format dates',
            ),
            $value instanceof \Stringable => (string) $value,
            default => throw RuntimeException::create(
                RuntimeError::AstNotStringable,
                get_debug_type($value),
                $expression,
                'pass a scalar, a Stringable or a | converter result',
            ),
        };
    }

    /**
     * The `+` operator: both operands numeric (int, float, numeric
     * string) -> PHP addition; either operand a string -> concat;
     * both arrays -> PHP array union; anything else -> clear error.
     *
     * @return int|float|string|array<mixed>
     */
    public static function plus(mixed $a, mixed $b): int|float|string|array
    {
        if (is_numeric($a) && is_numeric($b)) {
            return $a + $b;
        }
        if (is_array($a) || is_array($b)) {
            if (is_array($a) && is_array($b)) {
                return $a + $b;
            }
            throw RuntimeException::create(RuntimeError::AstInvalidOperandTypes, '+', get_debug_type($a), get_debug_type($b));
        }
        if (is_string($a) || is_string($b)) {
            return self::stringify($a) . self::stringify($b);
        }
        throw RuntimeException::create(RuntimeError::AstInvalidOperandTypes, '+', get_debug_type($a), get_debug_type($b));
    }

    /** PHP `get_debug_type`: 'int', 'float', 'string', 'bool', 'null', 'array', class name. */
    public static function typeOf(mixed $value): string
    {
        return get_debug_type($value);
    }

    /**
     * `instanceof`: the right side must evaluate to a class-string
     * (PHP class or interface). Anything else -> false.
     */
    public static function instanceOf(mixed $left, mixed $right): bool
    {
        if (!is_string($right) || $right === '') {
            return false;
        }
        return is_object($left)
            && (class_exists($right) || interface_exists($right))
            && $left instanceof $right;
    }

    /**
     * `name in x`: array key exists, or a publicly reachable member
     * (property/method) exists on the object.
     */
    public static function in(mixed $name, mixed $container): bool
    {
        if ($container === null || is_scalar($container)) {
            return false;
        }
        $key = is_scalar($name) ? (string) $name : '';
        return self::memberExists($container, $key);
    }

    /**
     * Whether a member is publicly reachable: array key exists,
     * ArrayAccess offset, public property/method, `__isset`/`__get`,
     * `__call`.
     */
    public static function memberExists(mixed $ctx, string|int $name): bool
    {
        if (is_array($ctx)) {
            return array_key_exists($name, $ctx);
        }
        if (!is_object($ctx)) {
            return false;
        }
        $prop = (string) $name;
        if (property_exists($ctx, $prop)) {
            if ((new \ReflectionProperty($ctx, $prop))->isPublic()) {
                return true;
            }
            return method_exists($ctx, '__isset') && isset($ctx->$prop);
        }
        if (isset($ctx->$prop)) {
            return true;
        }
        if ($ctx instanceof \ArrayAccess) {
            try {
                if ($ctx->offsetExists($prop)) {
                    return true;
                }
            } catch (\Throwable) {
            }
        }
        if (method_exists($ctx, $prop)) {
            return (new \ReflectionMethod($ctx, $prop))->isPublic() || method_exists($ctx, '__call');
        }
        return false;
    }

    /**
     * Read a member off a value. Missing members yield null.
     * - arrays: key access
     * - objects: public props (incl. magic __get/__isset and hooked
     *   props), ArrayAccess, public methods as bound Closures
     * Non-public members raise AstNonPublicMemberAccess.
     */
    public static function getMember(mixed $instance, string|int|float $name, bool $forCall = false): mixed
    {
        if ($instance === null) {
            return null;
        }
        $key = (string) $name;

        if ($instance instanceof \Throwable) {
            return match ($key) {
                'message' => $instance->getMessage(),
                'code' => $instance->getCode(),
                'file' => $instance->getFile(),
                'line' => $instance->getLine(),
                default => null,
            };
        }

        if (is_array($instance)) {
            if ($key === 'length') {
                throw RuntimeException::create(RuntimeError::AstLengthNotSupported, 'array');
            }
            $k = is_numeric($key) && (string) (int) $key === $key ? (int) $key : $key;
            if ($forCall && !array_key_exists($k, $instance)) {
                throw RuntimeException::create(RuntimeError::AstScalarHasNoMethods, 'array', $key);
            }
            return $instance[$k] ?? null;
        }

        if (!is_object($instance)) {
            // scalars have no members, but missing reads are still forgiving;
            // .length and method calls point at converters instead
            if ($key === 'length' && is_string($instance)) {
                throw RuntimeException::create(RuntimeError::AstLengthNotSupported, 'string');
            }
            if ($forCall) {
                throw RuntimeException::create(RuntimeError::AstScalarHasNoMethods, get_debug_type($instance), $key);
            }
            return null;
        }

        if ($instance instanceof \ArrayAccess) {
            try {
                if ($instance->offsetExists($key)) {
                    return $instance->offsetGet($key);
                }
            } catch (\Throwable) {
            }
        }
        if (isset($instance->$key) || property_exists($instance, $key)) {
            $prop = new \ReflectionProperty($instance, $key);
            if (!$prop->isPublic()) {
                // __get is the public contract for otherwise-inaccessible members
                if (method_exists($instance, '__get')) {
                    return $instance->$key;
                }
                throw RuntimeException::create(RuntimeError::AstNonPublicMemberAccess, $instance::class, $key);
            }
            if (!isset($instance->$key)) {
                // declared but uninitialized typed property -> null
                return null;
            }
            return $instance->$key;
        }
        if (method_exists($instance, $key)) {
            $method = new \ReflectionMethod($instance, $key);
            if (!$method->isPublic()) {
                if (method_exists($instance, '__call')) {
                    return static fn (mixed ...$args): mixed => $instance->$key(...$args);
                }
                throw RuntimeException::create(RuntimeError::AstNonPublicMemberAccess, $instance::class, $key);
            }
            /** @var callable */
            $callable = [$instance, $key];
            return \Closure::fromCallable($callable);
        }
        if ($forCall && method_exists($instance, '__call')) {
            return static fn (mixed ...$args): mixed => $instance->$key(...$args);
        }
        if (method_exists($instance, '__get')) {
            return $instance->$key;
        }
        return null;
    }

    /**
     * Write a member on a value (assignment target). The array form
     * requires a reference; callers use setMemberRef.
     */
    public static function setMemberRef(mixed &$instance, string|int $name, mixed $value): void
    {
        if (is_array($instance)) {
            $k = is_string($name) && is_numeric($name) && (string) (int) $name === $name ? (int) $name : $name;
            $instance[$k] = $value;
            return;
        }
        if (is_object($instance)) {
            $key = (string) $name;
            if ($instance instanceof \ArrayAccess) {
                try {
                    $instance->offsetSet($key, $value);
                    return;
                } catch (\Throwable) {
                }
            }
            if (property_exists($instance, $key)
                && !(new \ReflectionProperty($instance, $key))->isPublic()
                && !method_exists($instance, '__set')
            ) {
                throw RuntimeException::create(RuntimeError::AstNonPublicMemberAccess, $instance::class, $key);
            }
            $instance->$key = $value;
            return;
        }
        // primitives: property assignment does nothing
    }

    /** @param array<mixed> $value */
    public static function isList(array $value): bool
    {
        return array_is_list($value);
    }

    /** A non-negative integer index. */
    public static function isArrayIndex(mixed $key): bool
    {
        if (is_int($key)) {
            return $key >= 0;
        }
        if (is_string($key) && $key !== '' && ctype_digit($key)) {
            return (int) $key < PHP_INT_MAX && (string) (int) $key === $key;
        }
        return false;
    }

    /**
     * Whether a value is callable from a template: Closures and
     * `[$obj, 'method']` pairs. Plain strings are data, never callables.
     */
    public static function isCallable(mixed $fn): bool
    {
        return $fn instanceof \Closure
            || (is_array($fn)
                && isset($fn[0], $fn[1])
                && is_object($fn[0])
                && is_string($fn[1])
                && is_callable($fn));
    }

    /** @param list<mixed> $args */
    public static function call(mixed $fn, array $args): mixed
    {
        if ($fn instanceof \Closure) {
            return $fn(...$args);
        }
        if (is_array($fn) && isset($fn[0], $fn[1]) && is_object($fn[0]) && is_string($fn[1]) && is_callable($fn)) {
            return $fn(...$args);
        }
        throw RuntimeException::create(RuntimeError::AstNotAFunction);
    }
}
