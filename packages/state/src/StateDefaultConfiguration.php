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

        $container->registerResolver(StoreRegistry::class, new class ($defs) implements \Aurelia\Kernel\ResolverInterface {
            /** @param array<string, array{0: mixed, 1: array<int|string, \Closure>}> $defs */
            public function __construct(private readonly array $defs)
            {
            }

            public function resolve(Container $handler, Container $requestor): mixed
            {
                // one registry per request: reuse the instance an
                // ancestor already resolved (component containers
                // create children)
                for ($c = $requestor; $c !== null; $c = $c->getParent()) {
                    $existing = $c->getResolver(StoreRegistry::class, false);
                    if ($existing !== null && $existing !== $this) {
                        return $c->get(StoreRegistry::class);
                    }
                }
                $registry = new StoreRegistry();
                foreach ($this->defs as $name => [$initial, $handlers]) {
                    $registry->registerStore($name, new Store(self::copy($initial), array_values($handlers), $name));
                }
                // register on the top container of the requestor's
                // chain under the resolver's owner — the request
                // container — so sibling branches (layout components,
                // routed pages) share one store, not just the
                // requestor's subtree
                $target = $requestor;
                while (($p = $target->getParent()) !== null && $p !== $handler) {
                    $target = $p;
                }
                if ($target !== $handler) {
                    Registration::instance(StoreRegistry::class, $registry)->register($target);
                    if (isset($this->defs['default']) && !$target->has(Store::class)) {
                        Registration::instance(Store::class, $registry->getStore('default'))->register($target);
                    }
                }
                return $registry;
            }

            private static function copy(mixed $value): mixed
            {
                return is_array($value) || is_object($value)
                    ? unserialize(serialize($value))
                    : $value;
            }

            public function getFactory(Container $container): ?\Aurelia\Kernel\Factory
            {
                return null;
            }
        });

        $container->registerResolver(Store::class, new class implements \Aurelia\Kernel\ResolverInterface {
            public function resolve(Container $handler, Container $requestor): mixed
            {
                for ($c = $requestor; $c !== null; $c = $c->getParent()) {
                    $existing = $c->getResolver(Store::class, false);
                    if ($existing !== null && $existing !== $this) {
                        return $c->get(Store::class);
                    }
                }
                return $requestor->get(StoreRegistry::class)->getStore('default');
            }

            public function getFactory(Container $container): ?\Aurelia\Kernel\Factory
            {
                return null;
            }
        });

        Resources::register(
            $container,
            StateBindingBehavior::class,
            StateBindingCommand::class,
            DispatchBindingCommand::class,
            FromStateLifecycleHooks::class,
        );
        return null;
    }
}
