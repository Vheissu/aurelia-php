<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\RegistryInterface;
use Aurelia\RuntimeHtml\Definitions;
use Aurelia\RuntimeHtml\ResourceResolver;

/**
 * Registers the router: options, the `Router` service (transient —
 * one per request container), the `<au-viewport>` element and the
 * `load`/`href` custom attributes.
 *
 * Usage:
 *   $au->register(RouterConfiguration::class);                  // defaults
 *   $au->register(RouterConfiguration::customize(['basePath' => '/app']));
 */
final class RouterConfiguration
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function customize(array $options = []): RegistryInterface
    {
        return new class ($options) implements RegistryInterface {
            /** @param array<string, mixed> $options */
            public function __construct(
                private readonly array $options,
            ) {
            }

            public function register(Container $container): mixed
            {
                RouterConfiguration::registerOptions($container, $this->options);
                return null;
            }
        };
    }

    /**
     * Register-with-defaults path for
     * `$au->register(RouterConfiguration::class)`.
     */
    public static function register(Container $container): void
    {
        self::registerOptions($container, []);
    }

    /**
     * @param array<string, mixed> $options
     */
    public static function registerOptions(Container $container, array $options): void
    {
        Registration::instance(RouterOptions::class, RouterOptions::create($options))->register($container);

        // per-request Router: the request container resolves a fresh
        // instance so no request state survives in long-running workers.
        // On first resolution the instance is registered into the
        // requesting container so the whole request subtree shares it.
        $container->registerResolver(
            Router::class,
            new class implements \Aurelia\Kernel\ResolverInterface {
                public function resolve(Container $handler, Container $requestor): mixed
                {
                    $router = Router::create($requestor);
                    // register on the top container of the requestor's
                    // chain under the resolver's owner — the request
                    // container — so sibling branches share one Router
                    $target = $requestor;
                    while (($p = $target->getParent()) !== null && $p !== $handler) {
                        $target = $p;
                    }
                    if ($target !== $handler) {
                        Registration::instance(Router::class, $router)->register($target);
                    }
                    return $router;
                }

                public function getFactory(Container $container): ?\Aurelia\Kernel\Factory
                {
                    return null;
                }
            },
        );

        foreach ([Resources\AuViewportElement::class, Resources\LoadAttribute::class, Resources\HrefAttribute::class] as $res) {
            \Aurelia\RuntimeHtml\Resources::register($container, $res);
        }
    }
}
