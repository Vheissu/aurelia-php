<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

final class ContainerConfiguration
{
    public static ?self $default = null;

    private function __construct(
        public readonly bool $inheritParentResources,
        /** @var \Closure(mixed, Container): ResolverInterface */
        public readonly \Closure $defaultResolver,
    ) {
    }

    public static function default(): self
    {
        return self::$default ??= self::from([]);
    }

    /**
     * @param array{inheritParentResources?: bool, defaultResolver?: callable(mixed, Container): ResolverInterface}|self|null $config
     */
    public static function from(array|self|null $config): self
    {
        if ($config === null || $config === self::$default) {
            return self::default();
        }
        if ($config instanceof self) {
            return $config;
        }
        return new self(
            $config['inheritParentResources'] ?? false,
            \Closure::fromCallable($config['defaultResolver'] ?? [DefaultResolver::class, 'singleton']),
        );
    }
}
