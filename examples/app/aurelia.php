<?php

declare(strict_types=1);

// Boots the app for the front controller, the tests and the aurelia CLI
// (`aurelia routes`, `aurelia optimize`). Must return the configured
// Aurelia instance (or a callable returning one).

use Aurelia\Aurelia;
use Aurelia\Dialog\DialogConfiguration;
use Aurelia\I18n\I18nConfiguration;
use Aurelia\I18n\I18nConfigurationOptions;
use Aurelia\Kernel\Container;
use Aurelia\RuntimeHtml\AppTask;
use Aurelia\RuntimeHtml\Request;
use Aurelia\State\Store;
use Aurelia\Router\RouteTree;
use Aurelia\Router\RouterConfiguration;
use Aurelia\State\StateDefaultConfiguration;
use Aurelia\ValidationI18n\ValidationI18nConfiguration;
use Aurelia\ValidationI18n\ValidationI18nCustomizationOptions;
use Examples\App\MyApp;

require __DIR__ . '/../../vendor/autoload.php';

$au = new Aurelia();
$au->register(
    RouterConfiguration::customize([
        'buildTitle' => static function (RouteTree $tree): string {
            $title = $tree->getTitle(' | ');
            return $title === '' ? 'Aurelia PHP' : $title . ' | Aurelia PHP';
        },
    ]),
    // localized validation messages (replaces ValidationHtmlConfiguration)
    ValidationI18nConfiguration::customize(static function (ValidationI18nCustomizationOptions $o): void {
        $o->defaultKeyPrefix = 'validation';
    }),
    I18nConfiguration::customize(static function (I18nConfigurationOptions $o): void {
        $o->fallbackLng = 'en';
        $o->resourcesPath = __DIR__ . '/i18n';
    }),
    StateDefaultConfiguration::init(['cartCount' => 0], static function (array $s, mixed $action): array {
        if ($action === 'add') {
            $s['cartCount']++;
        }
        return $s;
    }),
    DialogConfiguration::customize(),

    // ?add=n increments the cart for this request. Templates render
    // top-down in one pass, so side effects that the page must reflect
    // have to run before render — a hydrating task, not `loading()`.
    AppTask::hydrating(static function (Container $c): void {
        if ((string) ($c->get(Request::class)->query['add'] ?? '') !== '') {
            $c->get(Store::class)->dispatch('add');
        }
    }),
);

$manifest = __DIR__ . '/aurelia-manifest.php';
if (is_file($manifest)) {
    $au->useManifest($manifest);
} else {
    $au->discover(__DIR__ . '/src', 'Examples\App\\');
}

$au->app(MyApp::class, __DIR__ . '/index.html');

return $au;
