<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

use Psr\Container\ContainerInterface;

/**
 * The Aurelia DI container. Implements PSR-11.
 *
 * Keys are strings (class-strings, resource keys like "au:resource:kind:name",
 * arbitrary string keys) or ResolverInterface instances.
 */
final class Container implements ContainerInterface, DisposableInterface
{
    private static int $containerId = 0;

    /**
     * The ambient container while a resolution/constructor is running.
     * Restored on nesting and exceptions; only meaningful during a `get`.
     * @internal
     */
    public static ?Container $currentContainer = null;

    public readonly int $id;
    public readonly Container $root;

    /** @var array<string, ResolverInterface> */
    private array $resolvers = [];

    /**
     * A map of Factory per Constructor (Type) of this container tree.
     * Factories are "global" per container tree.
     * @var array<class-string, Factory>
     */
    private array $factories;

    /**
     * A map of all resource resolvers by their key.
     * @var array<string, ResolverInterface>
     */
    private array $res = [];

    /** @var array<string, ResolverInterface> */
    private array $disposableResolvers = [];

    private int $registerDepth = 0;

    private readonly ?Container $parent;
    private readonly ContainerConfiguration $config;

    public function __construct(?Container $parent, ContainerConfiguration $config)
    {
        $this->parent = $parent;
        $this->config = $config;
        $this->id = ++self::$containerId;

        if ($parent === null) {
            $this->root = $this;
            $this->factories = [];
        } else {
            $this->root = $parent->root;
            $this->factories = &$parent->factories;

            if ($config->inheritParentResources) {
                foreach ($parent->res as $key => $resolver) {
                    $this->registerResolver($key, $resolver);
                }
            }
        }

        $containerResolver = new class implements ResolverInterface {
            public function resolve(Container $handler, Container $requestor): mixed
            {
                return $requestor;
            }

            public function getFactory(Container $container): ?Factory
            {
                return null;
            }
        };
        $this->resolvers[self::keyHash(Container::class)] = $containerResolver;
        $this->resolvers[self::keyHash(ContainerInterface::class)] = $containerResolver;
    }

    public function getParent(): ?Container
    {
        return $this->parent;
    }

    public function getDepth(): int
    {
        return $this->parent === null ? 0 : $this->parent->getDepth() + 1;
    }

    public function register(mixed ...$params): self
    {
        if (++$this->registerDepth === 100) {
            --$this->registerDepth;
            throw KernelException::create(KernelError::UnableAutoRegister, implode(', ', array_map(fn ($p) => is_object($p) ? $p::class : get_debug_type($p), $params)));
        }
        try {
            foreach ($params as $current) {
                if (!is_object($current) && !is_string($current) && !is_array($current)) {
                    continue;
                }
                if ($current instanceof RegistryInterface) {
                    $current->register($this);
                } elseif ($current instanceof RegistrationInterface) {
                    $current->register($this);
                } elseif (is_string($current) && (class_exists($current) || interface_exists($current))) {
                    $this->registerClass($current);
                } elseif (is_array($current)) {
                    foreach ($current as $value) {
                        if (is_object($value) || (is_string($value) && class_exists($value)) || is_array($value)) {
                            $this->register($value);
                        }
                    }
                }
            }
        } finally {
            --$this->registerDepth;
        }
        return $this;
    }

    /**
     * Register a class-string: honors a static `register` method, the `#[Transient]` /
     * `#[Singleton]` attributes and an `$au` static resource definition; otherwise
     * registers the class as a singleton.
     */
    /** @param class-string $class */
    private function registerClass(string $class): void
    {
        $au = $this->resourceDefinition($class);
        if ($au !== null) {
            $aliases = $au['aliases'] ?? [];
            $key = 'au:resource:' . $au['type'] . ':' . $au['name'];
            if (!$this->has($key, false)) {
                Registration::aliasTo($class, $key)->register($this);
                if (!$this->has($class, false)) {
                    Registration::singleton($class, $class)->register($this);
                }
                foreach ($aliases as $alias) {
                    $aliasKey = 'au:resource:' . $au['type'] . ':' . $alias;
                    if (!$this->has($aliasKey, false)) {
                        Registration::aliasTo($class, $aliasKey)->register($this);
                    }
                }
            }
            return;
        }

        if ($this->classHasRegister($class)) {
            $class::register($this);
            return;
        }

        if ($this->isTransient($class)) {
            Registration::transient($class, $class)->register($this);
        } else {
            Registration::singleton($class, $class)->register($this);
        }
    }

    /** @internal */
    /** @param class-string $class */
    private function registerSelfRegistrable(string $class, Container $handler): ResolverInterface
    {
        // classes carrying #[Transient]/#[Singleton] or a static register() act as
        // their own registry, mirroring the decorated RegisterSelf shape
        $resolver = $this->invokeClassRegister($class, $handler);
        if ($resolver instanceof ResolverInterface) {
            return $resolver;
        }
        $newResolver = $handler->resolvers[self::keyHash($class)] ?? null;
        if ($newResolver !== null) {
            return $newResolver;
        }
        throw KernelException::create(KernelError::NullResolverFromRegister, $class);
    }

    /** @param class-string $class */
    private function invokeClassRegister(string $class, Container $handler): mixed
    {
        if ($this->classHasRegister($class)) {
            return $class::register($handler);
        }
        if ($this->isTransient($class)) {
            return Registration::transient($class, $class)->register($handler);
        }
        // default (and #[Singleton]) is a singleton registration
        return Registration::singleton($class, $class)->register($handler);
    }

    /** @param class-string $class */
    private function classHasRegister(string $class): bool
    {
        if (!method_exists($class, 'register')) {
            return false;
        }
        $m = new \ReflectionMethod($class, 'register');
        return $m->isStatic() && $m->isPublic();
    }

    /** @param class-string $class */
    private function isTransient(string $class): bool
    {
        return (new \ReflectionClass($class))->getAttributes(Transient::class) !== [];
    }

    /**
     * @param class-string $class
     * @return array{type: string, name: string, aliases?: list<string>}|null
     */
    private function resourceDefinition(string $class): ?array
    {
        if (!property_exists($class, 'au')) {
            return null;
        }
        /** @var mixed $au */
        $au = (new \ReflectionClass($class))->getStaticPropertyValue('au');
        if (!is_array($au) || !is_string($au['type'] ?? null) || !is_string($au['name'] ?? null)) {
            return null;
        }
        return $au;
    }

    public function registerResolver(mixed $key, ResolverInterface $resolver, bool $isDisposable = false): ResolverInterface
    {
        $this->validateKey($key);
        $hash = self::keyHash($key);

        $result = $this->resolvers[$hash] ?? null;

        if (self::isResourceKey($key)) {
            // resource keys are single-valued per level: the last
            // registration wins, so app resources can override
            // built-ins and child containers shadow parents
            $this->resolvers[$hash] = $resolver;
            $this->res[$key] = $resolver;
        } elseif ($result === null) {
            $this->resolvers[$hash] = $resolver;
        } elseif ($result instanceof Resolver && $result->strategy === ResolverStrategy::ArrayStrategy) {
            assert(is_array($result->state));
            $result->state[] = $resolver;
        } else {
            $this->resolvers[$hash] = new Resolver($key, ResolverStrategy::ArrayStrategy, [$result, $resolver]);
        }

        if ($isDisposable) {
            $this->disposableResolvers[$hash] = $resolver;
        }

        return $resolver;
    }

    public function deregister(mixed $key): void
    {
        $this->validateKey($key);
        $hash = self::keyHash($key);

        $resolver = $this->resolvers[$hash] ?? null;
        if ($resolver !== null) {
            unset($this->resolvers[$hash]);

            if (self::isResourceKey($key)) {
                unset($this->res[$key]);
            }

            if (isset($this->disposableResolvers[$hash])) {
                if ($resolver instanceof DisposableInterface) {
                    $resolver->dispose();
                }
                unset($this->disposableResolvers[$hash]);
            }
        }
    }

    /** @param callable(object): object $transformer */
    public function registerTransformer(mixed $key, callable $transformer): bool
    {
        $resolver = $this->getResolver($key);

        if ($resolver === null) {
            return false;
        }

        $factory = $resolver->getFactory($this);
        if ($factory === null) {
            return false;
        }
        $factory->registerTransformer(\Closure::fromCallable($transformer));
        return true;
    }

    public function getResolver(mixed $key, bool $autoRegister = true): ?ResolverInterface
    {
        $this->validateKey($key);

        if ($key instanceof ResolverInterface) {
            return $key;
        }

        $previousContainer = self::$currentContainer;
        self::$currentContainer = $this;
        $current = $this;

        try {
            while (true) {
                $resolver = $current->resolvers[self::keyHash($key)] ?? null;

                if ($resolver === null) {
                    if ($current->parent === null) {
                        $handler = self::isRegisterInRequester($key) ? $this : $current;
                        if ($autoRegister) {
                            return $this->jitRegister($key, $handler);
                        }
                        return null;
                    }
                    $current = $current->parent;
                } else {
                    return $resolver;
                }
            }
        } finally {
            self::$currentContainer = $previousContainer;
        }
    }

    public function has(string|ResolverInterface $key, bool $searchAncestors = false): bool
    {
        $hash = is_string($key) ? $key : self::keyHash($key);
        if (isset($this->resolvers[$hash])) {
            return true;
        }
        if (is_string($key) && self::isResourceKey($key) && isset($this->res[$key])) {
            return true;
        }
        return $searchAncestors && $this->parent !== null && $this->parent->has($key, true);
    }

    public function get(string|ResolverInterface $id): mixed
    {
        $key = $id;
        $this->validateKey($key);

        if ($key instanceof ResolverInterface) {
            return $key->resolve($this, $this);
        }

        $previousContainer = self::$currentContainer;
        $current = self::$currentContainer = $this;

        try {
            while (true) {
                $resolver = $current->resolvers[self::keyHash($key)] ?? null;

                if ($resolver === null) {
                    if ($current->parent === null) {
                        $handler = self::isRegisterInRequester($key) ? $this : $current;
                        $resolver = $this->jitRegister($key, $handler);
                        return $resolver->resolve($current, $this);
                    }
                    $current = $current->parent;
                } else {
                    return $resolver->resolve($current, $this);
                }
            }
        } finally {
            self::$currentContainer = $previousContainer;
        }
    }

    /** @return list<mixed> */
    public function getAll(mixed $key, bool $searchAncestors = false): array
    {
        $this->validateKey($key);

        $previousContainer = self::$currentContainer;
        $requestor = self::$currentContainer = $this;
        $current = $requestor;

        try {
            if ($searchAncestors) {
                $resolutions = [];
                do {
                    $resolver = $current->resolvers[self::keyHash($key)] ?? null;
                    if ($resolver !== null) {
                        array_push($resolutions, ...self::buildAllResponse($resolver, $current, $requestor));
                    }
                    $current = $current->parent;
                } while ($current !== null);
                return $resolutions;
            }

            while ($current !== null) {
                $resolver = $current->resolvers[self::keyHash($key)] ?? null;

                if ($resolver === null) {
                    $current = $current->parent;
                } else {
                    return self::buildAllResponse($resolver, $current, $requestor);
                }
            }
        } finally {
            self::$currentContainer = $previousContainer;
        }

        return [];
    }

    /**
     * @template T of object
     * @param class-string<T> $type
     * @param list<mixed>|null $dynamicDependencies
     * @return T
     */
    public function invoke(string $type, ?array $dynamicDependencies = null): object
    {
        if (!class_exists($type)) {
            throw KernelException::create(KernelError::NoConstructNativeFn, $type);
        }
        $previousContainer = self::$currentContainer;
        self::$currentContainer = $this;
        try {
            $resolvedDeps = [];
            foreach (DI::getDependencies($type) as $dep) {
                if ($dep->variadic) {
                    break;
                }
                $resolvedDeps[] = $this->resolveDependency($dep);
            }
            if ($dynamicDependencies !== null) {
                array_push($resolvedDeps, ...$dynamicDependencies);
            }
            return new $type(...$resolvedDeps);
        } finally {
            self::$currentContainer = $previousContainer;
        }
    }

    /**
     * Resolve one constructor dependency. A defaulted parameter whose
     * key is unregistered and not auto-instantiable (interface, abstract
     * or non-class key) falls back to its default instead of throwing.
     * @internal — shared by Factory::construct() and invoke() so both
     * resolve parameters identically.
     */
    public function resolveDependency(Dependency $dep): mixed
    {
        if ($dep->key === null) {
            return $dep->default;
        }
        if ($dep->hasDefault && is_string($dep->key) && !$this->has($dep->key, true)
            && (!class_exists($dep->key) || !(new \ReflectionClass($dep->key))->isInstantiable())) {
            return $dep->default;
        }
        return $this->get($dep->key);
    }

    public function hasFactory(string $key): bool
    {
        return isset($this->factories[$key]);
    }

    public function getFactory(mixed $type): Factory
    {
        if (is_string($type) && isset($this->factories[$type])) {
            return $this->factories[$type];
        }

        $realType = null;
        if ($type instanceof ResolverInterface) {
            $realType = $type->getFactory($this)?->type;
        } elseif (is_string($type) && class_exists($type)) {
            $realType = $type;
        } elseif (is_string($type)) {
            $realType = $this->getResolver($type, false)?->getFactory($this)?->type;
        }
        if (!is_string($realType) || !class_exists($realType)) {
            throw KernelException::create(KernelError::UnableJitNonConstructor, $type);
        }
        $factory = $this->factories[$realType] ?? null;
        if ($factory === null) {
            $ref = new \ReflectionClass($realType);
            if ($ref->isAbstract() || $ref->isInterface()) {
                throw KernelException::create(KernelError::NoConstructNativeFn, $realType);
            }
            $factory = $this->factories[$realType] = new Factory($realType, DI::getDependencies($realType));
        }
        return $factory;
    }

    /** @param class-string $key */
    public function registerFactory(string $key, Factory $factory): void
    {
        $this->factories[$key] = $factory;
    }

    /** @param array{inheritParentResources?: bool, defaultResolver?: callable}|ContainerConfiguration|null $config */
    public function createChild(array|ContainerConfiguration|null $config = null): self
    {
        if ($config === null && $this->config->inheritParentResources) {
            if ($this->config === ContainerConfiguration::default()) {
                return new Container($this, $this->config);
            }
            return new Container($this, ContainerConfiguration::from([
                'inheritParentResources' => false,
                'defaultResolver' => $this->config->defaultResolver,
            ]));
        }
        return new Container($this, ContainerConfiguration::from($config ?? $this->config));
    }

    public function disposeResolvers(): void
    {
        foreach ($this->disposableResolvers as $key => $disposable) {
            if ($disposable instanceof DisposableInterface) {
                $disposable->dispose();
            }
            unset($this->resolvers[$key], $this->disposableResolvers[$key]);
        }
        $this->disposableResolvers = [];
    }

    /**
     * Register the resource resolvers of another container into this one.
     * Semi-private API for manually wiring resources.
     */
    public function useResources(Container $container): void
    {
        foreach ($container->res as $key => $resolver) {
            $this->registerResolver($key, $resolver);
        }
    }

    /**
     * All `au:resource:*` keys visible from this container (own +
     * ancestors), optionally narrowed by key prefix
     * (`Resources::CONVERTER_PREFIX` lists every value-converter name).
     *
     * @return list<string>
     */
    public function resourceKeys(?string $prefix = null): array
    {
        $keys = [];
        for ($container = $this; $container !== null; $container = $container->parent) {
            foreach ($container->res as $key => $_resolver) {
                if ($prefix === null || str_starts_with($key, $prefix)) {
                    $keys[$key] = true;
                }
            }
        }
        return array_keys($keys);
    }

    /**
     * Find the class registered under a resource key.
     * Either find('kind', 'name') or find('au:resource:kind:name').
     */
    public function find(string $keyOrKind, ?string $name = null): ?string
    {
        $key = $name !== null ? 'au:resource:' . $keyOrKind . ':' . $name : $keyOrKind;
        $container = $this;
        $resolver = $container->res[$key] ?? null;
        if ($resolver === null) {
            $container = $container->root;
            $resolver = $container->res[$key] ?? null;
        }
        return $resolver?->getFactory($container)?->type;
    }

    public function dispose(): void
    {
        if ($this->disposableResolvers !== []) {
            $this->disposeResolvers();
        }
        $this->resolvers = [];
        if ($this->root === $this) {
            $this->factories = [];
            $this->res = [];
        }
    }

    private function jitRegister(mixed $key, Container $handler): ResolverInterface
    {
        if ($key instanceof RegistryInterface) {
            $registrationResolver = $key->register($handler);
            if (!$registrationResolver instanceof ResolverInterface) {
                $newResolver = $handler->resolvers[self::keyHash($key)] ?? null;
                if ($newResolver !== null) {
                    return $newResolver;
                }
                throw KernelException::create(KernelError::NullResolverFromRegister, $key);
            }
            return $registrationResolver;
        }

        if (!is_string($key)) {
            throw KernelNotFoundException::create(KernelError::UnableJitNonConstructor, $key);
        }

        if (interface_exists($key) || enum_exists($key)) {
            throw KernelNotFoundException::create(KernelError::NoJitInterface, $key);
        }

        if (!class_exists($key)) {
            throw KernelNotFoundException::create(KernelError::UnableJitNonConstructor, $key);
        }

        if ($this->classHasRegister($key) || (new \ReflectionClass($key))->getAttributes(Singleton::class) !== [] || $this->isTransient($key)) {
            return $this->registerSelfRegistrable($key, $handler);
        }

        $resolver = ($this->config->defaultResolver)($key, $handler);
        $handler->resolvers[self::keyHash($key)] = $resolver;
        return $resolver;
    }

    private static function isRegisterInRequester(mixed $key): bool
    {
        // equivalent of a RegisterSelf with registerInRequestor === true:
        // a class annotated with #[Singleton(scoped: true)] or exposing a truthy
        // static $registerInRequestor alongside a static register() method
        if (!is_string($key) || !class_exists($key)) {
            return false;
        }
        $ref = new \ReflectionClass($key);
        if (($ref->getAttributes(Singleton::class)[0] ?? null)?->newInstance()->scoped === true) {
            return true;
        }
        if ($ref->hasProperty('registerInRequestor') && $ref->getProperty('registerInRequestor')->isStatic()) {
            return (bool) $ref->getStaticPropertyValue('registerInRequestor');
        }
        return false;
    }

    /** @return list<mixed> */
    private static function buildAllResponse(ResolverInterface $resolver, Container $handler, Container $requestor): array
    {
        if ($resolver instanceof Resolver && $resolver->strategy === ResolverStrategy::ArrayStrategy) {
            assert(is_array($resolver->state));
            $results = [];
            foreach ($resolver->state as $r) {
                assert($r instanceof ResolverInterface);
                $results[] = $r->resolve($handler, $requestor);
            }
            return $results;
        }
        return [$resolver->resolve($handler, $requestor)];
    }

    private function validateKey(mixed $key): void
    {
        if ($key === null) {
            throw KernelException::create(KernelError::NullUndefinedKey);
        }
    }

    /** @internal */
    public static function keyHash(mixed $key): string
    {
        return is_string($key) ? $key : 'obj:' . spl_object_hash($key);
    }

    /** @internal */
    public static function isResourceKey(mixed $key): bool
    {
        return is_string($key) && str_contains($key, ':');
    }
}
