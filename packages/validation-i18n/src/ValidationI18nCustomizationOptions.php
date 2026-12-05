<?php

declare(strict_types=1);

namespace Aurelia\ValidationI18n;

use Aurelia\Validation\ValidationMessageProvider;



/**
 * Options for `ValidationI18nConfiguration::customize()`.
 * `messageProviderClass` substitutes a different provider class;
 * `defaultNamespace`/`defaultKeyPrefix` shape the i18n keys used for
 * messages and display names.
 */
final class ValidationI18nCustomizationOptions
{
    /** @var class-string<LocalizedValidationMessageProvider>|null */
    public ?string $messageProviderClass = null;
    public ?string $defaultNamespace = null;
    public ?string $defaultKeyPrefix = null;
}
