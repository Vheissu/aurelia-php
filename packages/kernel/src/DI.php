<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

final class DI
{
    /** @var array<class-string, list<Dependency>> */
    private static array $dependencyCache = [];

    /** @param array{inheritParentResources?: bool, defaultResolver?: callable}|ContainerConfiguration|null $config */
    public static function createContainer(array|ContainerConfiguration|null $config = null): Container
    {
        return new Container(null, ContainerConfiguration::from($config));
    }

    /**
     * Compute the constructor dependencies of a class: `static $inject` wins;
     * otherwise `#[Inject]` on a parameter overrides its type-derived key;
     * otherwise a non-builtin parameter type becomes the key (autowiring).
     * Builtin-typed parameters without `#[Inject]` resolve to their default
     * (or null), never to a container key. Results are cached per class.
     *
     * @param class-string $type
     * @return list<Dependency>
     */
    public static function getDependencies(string $type): array
    {
        return self::$dependencyCache[$type] ??= self::computeDependencies($type);
    }

    /**
     * @param class-string $type
     * @return list<Dependency>
     */
    private static function computeDependencies(string $type): array
    {
        $ref = new \ReflectionClass($type);

        if ($ref->hasProperty('inject')) {
            $prop = $ref->getProperty('inject');
            if ($prop->isStatic()) {
                $inject = $prop->getValue();
                if (is_array($inject)) {
                    $deps = [];
                    foreach (array_values($inject) as $key) {
                        $deps[] = new Dependency($key, false, null, false);
                    }
                    return $deps;
                }
            }
        }

        $ctor = $ref->getConstructor();
        if ($ctor === null) {
            return [];
        }

        $deps = [];
        foreach ($ctor->getParameters() as $param) {
            $injectAttr = $param->getAttributes(Inject::class)[0] ?? null;
            if ($injectAttr !== null) {
                /** @var Inject $inject */
                $inject = $injectAttr->newInstance();
                $deps[] = new Dependency($inject->key, $param->isDefaultValueAvailable(), $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null, $param->isVariadic());
                continue;
            }

            $paramType = $param->getType();
            if ($paramType instanceof \ReflectionNamedType && !$paramType->isBuiltin()) {
                $deps[] = new Dependency($paramType->getName(), $param->isDefaultValueAvailable(), $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null, $param->isVariadic());
                continue;
            }
            if ($paramType instanceof \ReflectionUnionType) {
                foreach ($paramType->getTypes() as $t) {
                    if ($t instanceof \ReflectionNamedType && !$t->isBuiltin()) {
                        $deps[] = new Dependency($t->getName(), $param->isDefaultValueAvailable(), $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null, $param->isVariadic());
                        continue 2;
                    }
                }
            }

            // builtin or untyped parameter: not a container key, use the default when present
            if ($param->isDefaultValueAvailable()) {
                $deps[] = new Dependency(null, true, $param->getDefaultValue(), $param->isVariadic());
            } elseif ($param->isVariadic()) {
                $deps[] = new Dependency(null, false, null, true);
            } elseif ($param->allowsNull()) {
                $deps[] = new Dependency(null, true, null, false);
            } else {
                throw KernelException::create(KernelError::UnableAutoRegister, $type . '::$' . $param->getName());
            }
        }
        return $deps;
    }

    /**
     * A transient registration for the class; register it with
     * `$container->register(DI::transient(Foo::class))`.
     * The `#[Transient]` attribute is the declarative equivalent.
     *
     * @param class-string $class
     */
    public static function transient(string $class): Resolver
    {
        return Registration::transient($class, $class);
    }

    /**
     * A singleton registration for the class; register it with
     * `$container->register(DI::singleton(Foo::class))`.
     * The `#[Singleton]` attribute is the declarative equivalent.
     *
     * @param class-string $class
     */
    public static function singleton(string $class): Resolver
    {
        return Registration::singleton($class, $class);
    }

    /**
     * One instance per scope container — the topmost container of the
     * requestor's chain below the resolver's owner; register it with
     * `$container->register(DI::scoped(Foo::class))`.
     *
     * @param class-string $class
     */
    public static function scoped(string $class): ScopedResolver
    {
        return Registration::scoped($class, static fn (Container $scope): object => $scope->invoke($class));
    }

    /** Resolve all registrations of a key. */
    public static function all(mixed $key, bool $searchAncestors = false): Resolver\All
    {
        return new Resolver\All($key, $searchAncestors);
    }

    /** Resolve a callable that returns the key value at call time. */
    public static function lazy(mixed $key): Resolver\Lazy
    {
        return new Resolver\Lazy($key);
    }

    /** Resolve the key when registered in the container tree, else null. */
    public static function optional(mixed $key): Resolver\OptionalResolver
    {
        return new Resolver\OptionalResolver($key);
    }

    /** Resolve a callable constructing a fresh instance of the key per call. */
    public static function factory(mixed $key): Resolver\FactoryResolver
    {
        return new Resolver\FactoryResolver($key);
    }

    /** Resolve the last registration of a key, or null. */
    public static function last(mixed $key): Resolver\Last
    {
        return new Resolver\Last($key);
    }

    /** Resolve only when the key is on the requesting container itself. */
    public static function own(mixed $key): Resolver\Own
    {
        return new Resolver\Own($key);
    }

    /** Resolve with resource semantics: requesting container, then root. */
    public static function resource(mixed $key): Resolver\ResourceResolver
    {
        return new Resolver\ResourceResolver($key);
    }

    /** Like resource(), but null when neither leaf nor root has the key. */
    public static function optionalResource(mixed $key): Resolver\OptionalResource
    {
        return new Resolver\OptionalResource($key);
    }

    /** Resolve all registrations with resource semantics (leaf + root). */
    public static function allResources(mixed $key): Resolver\AllResources
    {
        return new Resolver\AllResources($key);
    }

    /** Resolve a new instance of the key each time. */
    public static function newInstanceOf(mixed $key): Resolver\NewInstanceOf
    {
        return new Resolver\NewInstanceOf($key);
    }

    /** Resolve a new instance and register it on the requesting container. */
    public static function newInstanceForScope(mixed $key): Resolver\NewInstanceForScope
    {
        return new Resolver\NewInstanceForScope($key);
    }

    /** Always resolves to null. */
    public static function ignore(): Resolver\Ignore
    {
        return new Resolver\Ignore();
    }
}