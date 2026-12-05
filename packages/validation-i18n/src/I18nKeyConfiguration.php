<?php

declare(strict_types=1);

namespace Aurelia\ValidationI18n;



/**
 * Key naming for translated validation messages. The prefix used for every
 * lookup is `{defaultNamespace}:{defaultKeyPrefix}.` — either part may be
 * absent.
 */
final class I18nKeyConfiguration
{
    public function __construct(
        public readonly ?string $defaultNamespace = null,
        public readonly ?string $defaultKeyPrefix = null,
    ) {
    }

    public function key(string $key): string
    {
        $prefix = '';
        if ($this->defaultNamespace !== null) {
            $prefix = $this->defaultNamespace . ':';
        }
        if ($this->defaultKeyPrefix !== null) {
            $prefix .= $this->defaultKeyPrefix . '.';
        }
        return $prefix . $key;
    }
}
