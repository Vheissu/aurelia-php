<?php

declare(strict_types=1);

namespace Aurelia\Dialog;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\RegistryInterface;
use Aurelia\RuntimeHtml\AppTask;



/**
 * Registers the dialog feature:
 *
 * ```php
 * $au->register(DialogConfiguration::customize(function (DialogGlobalSettings $s) {
 *     $s->options['closedby'] = 'any';
 * }));
 * ```
 *
 * - `DialogService` is scoped so each request container shares one
 *   instance (components and `loading` hooks resolve it there),
 * - an `activated` AppTask materialises every opened dialog into the
 *   document body after the main render.
 */
final class DialogConfiguration
{
    /**
     * @param \Closure(DialogGlobalSettings): void $provider
     */
    public static function customize(?\Closure $provider = null): RegistryInterface
    {
        return new class ($provider) implements RegistryInterface {
            public function __construct(private readonly ?\Closure $provider)
            {
            }

            public function register(Container $container): mixed
            {
                $settings = new DialogGlobalSettings();
                if ($this->provider !== null) {
                    ($this->provider)($settings);
                }
                if ($container->has(DialogGlobalSettings::class, false)) {
                    $container->deregister(DialogGlobalSettings::class);
                }
                if ($container->has(DialogService::class, false)) {
                    $container->deregister(DialogService::class);
                }
                Registration::instance(DialogGlobalSettings::class, $settings)->register($container);
                // one DialogService per request container: the request
                // container resolves it lazily so both a routed page's
                // loading() and the render task share it — and sibling
                // branches see the same instance
                Registration::scoped(
                    DialogService::class,
                    static fn (Container $scope): DialogService => new DialogService(
                        $scope,
                        $scope->get(DialogGlobalSettings::class),
                    ),
                )->register($container);
                AppTask::activated(static function (Container $requestContainer): void {
                    DialogRenderTask::run($requestContainer);
                })->register($container);
                return null;
            }
        };
    }
}
