<?php

declare(strict_types=1);

namespace Examples\App\Hooks;

use Aurelia\I18n\I18N;
use Aurelia\Router\RouteNode;
use Aurelia\RuntimeHtml\LifecycleHooks;
use Aurelia\RuntimeHtml\Request;

/**
 * Router lifecycle hooks: `?lang=` switches the request locale before the
 * routed component binds; without it, I18N keeps the negotiated locale.
 */
#[LifecycleHooks]
final class LocaleHooks
{
    public function __construct(
        private readonly ?Request $request = null,
        private readonly ?I18N $i18n = null,
    ) {
    }

    public function loading(object $vm, array $params, RouteNode $next, ?RouteNode $current): void
    {
        $lang = $this->request?->query['lang'] ?? null;
        if (is_string($lang) && $lang !== '') {
            $this->i18n?->setLocale($lang);
        }
    }
}
