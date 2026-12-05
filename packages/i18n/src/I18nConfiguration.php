<?php

declare(strict_types=1);

namespace Aurelia\I18n;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\RegistryInterface;
use Aurelia\RuntimeHtml\Request;
use Aurelia\RuntimeHtml\Resources;

/**
 * `$au->register(I18nConfiguration::customize(fn (I18nConfigurationOptions $o) => ...))`
 *
 * The translator (loaded resources) is a process-level singleton; the
 * `I18N` service is request-scoped — resolved in the request container,
 * its locale negotiated from the request's Accept-Language.
 */
final class I18nConfiguration
{
    private function __construct()
    {
    }

    public static function customize(\Closure $provider): RegistryInterface
    {
        return new class ($provider) implements RegistryInterface {
            public function __construct(private readonly \Closure $provider)
            {
            }

            public function register(Container $container): mixed
            {
                $options = new I18nConfigurationOptions();
                ($this->provider)($options);
                I18nConfiguration::registerOptions($container, $options);
                return null;
            }
        };
    }

    public static function register(Container $container): void
    {
        self::registerOptions($container, new I18nConfigurationOptions());
    }

    public static function registerOptions(Container $container, I18nConfigurationOptions $options): void
    {
        if ($container->has(I18nConfigurationOptions::class, false)) {
            $container->deregister(I18nConfigurationOptions::class);
        }
        if ($container->has(I18N::class, false)) {
            $container->deregister(I18N::class);
        }
        Registration::instance(I18nConfigurationOptions::class, $options)->register($container);
        Registration::singleton(I18nTranslator::class, I18nTranslator::class)->register($container);

        // per-request I18N: resolved fresh in the request container, its
        // locale negotiated from Accept-Language
        Registration::scoped(
            I18N::class,
            static fn (Container $scope): I18N => new I18N(
                $scope->get(I18nTranslator::class),
                $scope->has(Request::class, true) ? $scope->get(Request::class) : null,
            ),
        )->register($container);

        Resources::register(
            $container,
            \Aurelia\I18n\Resources\TCustomAttribute::class,
            \Aurelia\I18n\Resources\TParamsCustomAttribute::class,
            ValueConverters\TValueConverter::class,
            ValueConverters\NfValueConverter::class,
            ValueConverters\DfValueConverter::class,
            ValueConverters\RtValueConverter::class,
            BindingBehaviors\TBindingBehavior::class,
            BindingBehaviors\NfBindingBehavior::class,
            BindingBehaviors\DfBindingBehavior::class,
            BindingBehaviors\RtBindingBehavior::class,
        );
    }
}
