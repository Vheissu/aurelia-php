<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/** @internal */
final class Factory
{
    /** @var list<\Closure(object): object>|null */
    private ?array $transformers = null;

    /**
     * @param class-string $type
     * @param list<Dependency> $dependencies
     */
    public function __construct(
        public readonly string $type,
        private readonly array $dependencies,
    ) {
    }

    /**
     * @param list<mixed>|null $dynamicDependencies
     */
    public function construct(Container $container, ?array $dynamicDependencies = null): object
    {
        $previousContainer = Container::$currentContainer;
        Container::$currentContainer = $container;
        try {
            $resolvedDeps = [];
            foreach ($this->dependencies as $dep) {
                if ($dep->variadic) {
                    break;
                }
                $resolvedDeps[] = $dep->key === null
                    ? $dep->default
                    : $container->get($dep->key);
            }
            if ($dynamicDependencies !== null) {
                array_push($resolvedDeps, ...$dynamicDependencies);
            }
            $instance = new $this->type(...$resolvedDeps);
            if ($this->transformers === null) {
                return $instance;
            }
            foreach ($this->transformers as $transform) {
                $instance = $transform($instance);
            }
            return $instance;
        } finally {
            Container::$currentContainer = $previousContainer;
        }
    }

    /** @param \Closure(object): object $transformer */
    public function registerTransformer(\Closure $transformer): void
    {
        $this->transformers ??= [];
        $this->transformers[] = $transformer;
    }
}
