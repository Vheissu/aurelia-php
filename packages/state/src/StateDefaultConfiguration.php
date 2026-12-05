<?php

declare(strict_types=1);

namespace Aurelia\State;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\RegistryInterface;
use Aurelia\RuntimeHtml\Resources;

/**
 * `$au->register(StateDefaultConfiguration::init($initialState, ...$handlers))`
 *
 * The `Store` is request-scoped: each request container resolves a fresh
 * store whose state starts as a deep copy of the registered initial
 * state — dispatches in one request never leak into the next.
 */
final class StateDefaultConfiguration implements RegistryInterface
{
    /** @var array<string, array{0: mixed, 1: array<int|string, \Closure>}> */
    private array $storeDefs = [];

    /**
     * @param \Closure ...$handlers `(state, action) => state`
     */
    public static function init(mixed $initialState, \Closure ...$handlers): self
    {
        $config = new self();
        $config->storeDefs['default'] = [$initialState, $handlers];
        return $config;
    }

    /**
     * Add a named store (`initStore('cart', $state, ...$handlers)`).
     */
    public function initStore(string $name, mixed $initialState, \Closure ...$handlers): self
    {
        $this->storeDefs[$name] = [$initialState, $handlers];
        return $this;
    }

    public function register(Container $container): mixed
    {
        $defs = $this->storeDefs;

        if ($container->has(StoreRegistry::class, false)) {
            $container->deregister(StoreRegistry::class);
        }
        if ($container->has(Store::class, false)) {
            $container->deregister(Store::class);
        }

        // one registry per request: resolved fresh in the request
        // container, its state a deep copy of the registered initial
        // states
        Registration::scoped(
            StoreRegistry::class,
            static function (Container $scope) use ($defs): StoreRegistry {
                $registry = new StoreRegistry();
                foreach ($defs as $name => [$initial, $handlers]) {
                    $registry->registerStore($name, new Store(self::copy($initial), array_values($handlers), $name));
                }
                return $registry;
            },
        )->register($container);

        Registration::scoped(
            Store::class,
            static fn (Container $scope): Store => $scope->get(StoreRegistry::class)->getStore('default'),
        )->register($container);

        Resources::register(
            $container,
            StateBindingBehavior::class,
            StateBindingCommand::class,
            DispatchBindingCommand::class,
            FromStateLifecycleHooks::class,
        );
        return null;
    }

    private static function copy(mixed $value): mixed
    {
        return is_array($value) || is_object($value)
            ? unserialize(serialize($value))
            : $value;
    }
}
