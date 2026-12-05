<?php

declare(strict_types=1);

namespace Aurelia\ValidationI18n;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\RegistryInterface;
use Aurelia\Validation\ValidationConfiguration;
use Aurelia\Validation\ValidationMessageProvider;
use Aurelia\ValidationHtml\ValidationHtmlConfiguration;



/**
 * Localized validation — registers the validation core + html resources
 * with `LocalizedValidationMessageProvider` as the message provider:
 *
 * ```php
 * $au->register(
 *     I18nConfiguration::customize(...),
 *     ValidationI18nConfiguration::customize(function (ValidationI18nCustomizationOptions $o) {
 *         $o->defaultNamespace = 'validation';
 *     }),
 * );
 * ```
 *
 * Locale is request-scoped, so no locale-change revalidation task is needed
 * (the TS `LocalizedValidationController` exists to re-render on locale
 * change, which a single server render cannot do).
 */
final class ValidationI18nConfiguration
{
    private function __construct()
    {
    }

    /**
     * @param \Closure(ValidationI18nCustomizationOptions): void $provider
     */
    public static function customize(\Closure $provider): RegistryInterface
    {
        return new class ($provider) implements RegistryInterface {
            public function __construct(private readonly \Closure $provider)
            {
            }

            public function register(Container $container): mixed
            {
                $options = new ValidationI18nCustomizationOptions();
                ($this->provider)($options);

                $keyConfig = new I18nKeyConfiguration($options->defaultNamespace, $options->defaultKeyPrefix);
                Registration::instance(I18nKeyConfiguration::class, $keyConfig)->register($container);

                // Per-request provider: a singleton would capture the first
                // request's I18N (and its negotiated locale). The resolver
                // caches one provider per requesting container in a WeakMap
                // instead of registering an instance — registering would
                // merge this resolver into an ArrayStrategy and self-recurse.
                $providerClass = $options->messageProviderClass ?? LocalizedValidationMessageProvider::class;
                $container->registerResolver(ValidationMessageProvider::class, new class ($providerClass) implements \Aurelia\Kernel\ResolverInterface {
                    /** @var \WeakMap<Container, ValidationMessageProvider>|null */
                    private ?\WeakMap $instances = null;

                    /** @param class-string<LocalizedValidationMessageProvider> $providerClass */
                    public function __construct(private readonly string $providerClass)
                    {
                    }

                    public function resolve(Container $handler, Container $requestor): mixed
                    {
                        $this->instances ??= new \WeakMap();
                        return $this->instances[$requestor] ??= new $this->providerClass(
                            $requestor->get(\Aurelia\I18n\I18N::class),
                            $requestor->has(I18nKeyConfiguration::class, true)
                                ? $requestor->get(I18nKeyConfiguration::class)
                                : null,
                            $requestor->get(\Aurelia\ExpressionParser\ExpressionParser::class),
                        );
                    }

                    public function getFactory(Container $container): ?\Aurelia\Kernel\Factory
                    {
                        return null;
                    }
                });

                // ValidationRules must resolve its deps through the requestor
                // (second callback arg): the stock callback uses $handler
                // (the root container), which would bind the provider to the
                // root's default-locale I18N. Registered before
                // ValidationHtmlConfiguration so its !has() guard skips the
                // stock registration.
                $container->registerResolver(\Aurelia\Validation\ValidationRules::class, new \Aurelia\Kernel\Resolver(
                    \Aurelia\Validation\ValidationRules::class,
                    \Aurelia\Kernel\ResolverStrategy::Callback,
                    static fn (Container $handler, Container $requestor) => new \Aurelia\Validation\ValidationRules(
                        $requestor->get(\Aurelia\ExpressionParser\ExpressionParser::class),
                        $requestor->get(ValidationMessageProvider::class),
                    ),
                ));
                ValidationHtmlConfiguration::register($container);
                return null;
            }
        };
    }

    public static function register(Container $container): void
    {
        self::customize(static function (): void {
        })->register($container);
    }
}
