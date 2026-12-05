<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Factory;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\ResolverInterface;
use Aurelia\RuntimeHtml\ViewEngines;
use Twig\Environment;

/**
 * Registers the Twig view engine:
 *
 *  - `Twig\Environment` — lazily-built root-container singleton
 *  - `ViewEngines` — 'twig' → `TwigViewEngine`
 *  - `TwigOptions` — the options instance the factory uses
 *
 * `TwigConfiguration::create()` registers defaults;
 * `::customize(fn (TwigOptions $o) => ...)` supplies your own.
 */
final class TwigConfiguration
{
    private function __construct()
    {
    }

    public static function create(): object
    {
        return self::customize(static function (TwigOptions $o): void {
        });
    }

    public static function customize(callable $configure): object
    {
        $options = new TwigOptions();
        $configure($options);
        return new class ($options) {
            public function __construct(
                private readonly TwigOptions $options,
            ) {
            }

            public function register(Container $container): void
            {
                // options are the configuration instance itself
                if ($container->has(TwigOptions::class)) {
                    $container->deregister(TwigOptions::class);
                }
                Registration::instance(TwigOptions::class, $this->options)->register($container);

                // replace an earlier Environment resolver wholesale —
                // a second registerResolver would merge into an
                // ArrayStrategy where the first keeps winning
                if ($container->has(Environment::class, false)) {
                    $container->deregister(Environment::class);
                }

                // root-container lazy singleton — one compiled-template
                // cache across requests, converters resolved per render
                $container->registerResolver(Environment::class, new class implements ResolverInterface {
                    private ?Environment $env = null;

                    public function resolve(Container $handler, Container $requestor): mixed
                    {
                        return $this->env ??= TwigEnvironmentFactory::create($handler);
                    }

                    public function getFactory(Container $container): ?Factory
                    {
                        return null;
                    }
                });

                $engines = $container->get(ViewEngines::class);
                $engines->register('twig', new TwigViewEngine($container));
            }
        };
    }
}
