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
 * - a `creating` AppTask registers a `DialogService` instance in each
 *   request container (components and `loading` hooks resolve it there),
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
                Registration::instance(DialogGlobalSettings::class, $settings)->register($container);
                // one DialogService per request container: registered
                // lazily where the Request instance lives (or, outside
                // handle(), in the resolving container) so both a routed
                // page's loading() and the render task share it
                $container->registerResolver(DialogService::class, new class implements \Aurelia\Kernel\ResolverInterface {
                    public function resolve(Container $handler, Container $requestor): mixed
                    {
                        $existing = $requestor->getResolver(DialogService::class, false);
                        if ($existing !== null && $existing !== $this) {
                            return $requestor->get(DialogService::class);
                        }
                        $target = $requestor;
                        for ($c = $requestor; $c !== null; $c = $c->getParent()) {
                            if ($c->has(\Aurelia\RuntimeHtml\Request::class, false)) {
                                $target = $c;
                                break;
                            }
                        }
                        $service = new DialogService(
                            $target,
                            $target->get(DialogGlobalSettings::class),
                        );
                        Registration::instance(DialogService::class, $service)->register($target);
                        return $service;
                    }

                    public function getFactory(Container $container): ?\Aurelia\Kernel\Factory
                    {
                        return null;
                    }
                });
                AppTask::activated(static function (Container $requestContainer): void {
                    DialogRenderTask::run($requestContainer);
                })->register($container);
                return null;
            }
        };
    }
}
