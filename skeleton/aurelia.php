<?php

declare(strict_types=1);

// Boots the app for the front controller and the aurelia CLI
// (`aurelia routes`, `aurelia optimize`). Must return the configured
// Aurelia instance (or a callable returning one).

use App\MyApp;
use Aurelia\Aurelia;
use Aurelia\Router\RouterConfiguration;

require __DIR__ . '/vendor/autoload.php';

$au = new Aurelia();
$au->register(RouterConfiguration::customize());

// production: `aurelia optimize` writes aurelia-manifest.php
$manifest = __DIR__ . '/aurelia-manifest.php';
if (is_file($manifest)) {
    $au->useManifest($manifest);
} else {
    $au->discover(__DIR__ . '/src', 'App\\');
}

$au->app(MyApp::class, __DIR__ . '/index.html');

return $au;
