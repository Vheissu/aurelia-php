<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\RegistryInterface;
use Aurelia\RuntimeHtml\Resources;
use Aurelia\Validation\ValidationConfiguration;
use Aurelia\Validation\ValidationCustomizationOptions;

/**
 * `$au->register(ValidationHtmlConfiguration::class)` — registers the
 * validation core plus the `& validate` behavior, `validation-errors`
 * attribute and `validation-container` element.
 */
final class ValidationHtmlConfiguration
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
                ValidationConfiguration::customize($this->provider)->register($container);
                ValidationHtmlConfiguration::register($container);
                return null;
            }
        };
    }

    public static function register(Container $container): void
    {
        ValidationConfiguration::registerOptions($container, new ValidationCustomizationOptions());
        Resources::register(
            $container,
            ValidateBindingBehavior::class,
            ValidationErrorsCustomAttribute::class,
            ValidationContainerCustomElement::class,
        );
    }
}
