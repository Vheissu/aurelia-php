<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\Kernel\RegistryInterface;

/**
 * `$au->register(ValidationConfiguration::class)` or
 * `::customize(fn (ValidationCustomizationOptions $o) => ...)`.
 */
final class ValidationConfiguration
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
                $options = new ValidationCustomizationOptions();
                ($this->provider)($options);
                ValidationConfiguration::registerOptions($container, $options);
                return null;
            }
        };
    }

    public static function register(Container $container): void
    {
        self::registerOptions($container, new ValidationCustomizationOptions());
    }

    public static function registerOptions(Container $container, ValidationCustomizationOptions $options): void
    {
        if (!$container->has(ValidationMessageProvider::class)) {
            Registration::singleton(ValidationMessageProvider::class, $options->messageProviderClass ?? ValidationMessageProvider::class)->register($container);
        }
        if (!$container->has(ValidationRules::class)) {
            Registration::callback(ValidationRules::class, fn (Container $c) => new ValidationRules(
                $c->get(\Aurelia\ExpressionParser\ExpressionParser::class),
                $c->get(ValidationMessageProvider::class),
            ))->register($container);
        }
        if (!$container->has(StandardValidator::class)) {
            Registration::singleton(StandardValidator::class, StandardValidator::class)->register($container);
        }
    }
}

final class ValidationCustomizationOptions
{
    /** @var class-string<ValidationMessageProvider>|null */
    public ?string $messageProviderClass = null;
}
