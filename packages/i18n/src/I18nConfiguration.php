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
        Registration::instance(I18nConfigurationOptions::class, $options)->register($container);
        Registration::singleton(I18nTranslator::class, I18nTranslator::class)->register($container);

        // per-request I18N: resolved fresh in the request container, its
        // locale negotiated from Accept-Language
        $container->registerResolver(I18N::class, new class implements \Aurelia\Kernel\ResolverInterface {
            public function resolve(Container $handler, Container $requestor): mixed
            {
                // one I18N per request: if this or an ancestor container
                // already resolved one (its resolver is no longer this
                // factory), reuse it instead of re-negotiating the locale
                for ($c = $requestor; $c !== null; $c = $c->getParent()) {
                    $existing = $c->getResolver(I18N::class, false);
                    if ($existing !== null && $existing !== $this) {
                        return $c->get(I18N::class);
                    }
                }
                $i18n = new I18N(
                    $requestor->get(I18nTranslator::class),
                    $requestor->has(Request::class, true) ? $requestor->get(Request::class) : null,
                );
                // register on the top container of the requestor's
                // chain under the resolver's owner — the request
                // container — so sibling branches (layout components,
                // routed pages) share one I18N, not just the
                // requestor's subtree
                $target = $requestor;
                while (($p = $target->getParent()) !== null && $p !== $handler) {
                    $target = $p;
                }
                if ($target !== $handler) {
                    Registration::instance(I18N::class, $i18n)->register($target);
                }
                return $i18n;
            }

            public function getFactory(Container $container): ?\Aurelia\Kernel\Factory
            {
                return null;
            }
        });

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
