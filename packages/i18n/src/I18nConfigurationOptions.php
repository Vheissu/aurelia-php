<?php

declare(strict_types=1);

namespace Aurelia\I18n;

/**
 * i18next-compatible options. `resources` is `[lng => [ns => [key => template]]]`
 * — or `resourcesPath` points at a dir holding `{lng}/{ns}.json`.
 */
final class I18nConfigurationOptions
{
    public string $lng = 'en';

    /** @var string|list<string> */
    public string|array $fallbackLng = 'en';

    /** @var list<string> */
    public array $ns = ['translation'];

    public string $defaultNS = 'translation';

    /** @var array<string, array<string, array<string, string>>> */
    public array $resources = [];

    public ?string $resourcesPath = null;

    public string $keySeparator = '.';

    public string $nsSeparator = ':';

    public string $defaultValue = '';
}
