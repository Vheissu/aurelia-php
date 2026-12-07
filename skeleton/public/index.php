<?php

declare(strict_types=1);

use Aurelia\RuntimeHtml\Request;

// let the built-in server serve real files (app.css, …) — but only
// files contained inside this directory (realpath guards `..`)
if (PHP_SAPI === 'cli-server') {
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $file = is_string($path) ? realpath(__DIR__ . $path) : false;
    if ($file !== false && is_file($file) && $file !== __FILE__ && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR)) {
        return false;
    }
}

$au = require dirname(__DIR__) . '/aurelia.php';
if ($au instanceof \Closure) {
    $au = $au();
}

$au->handle(Request::fromGlobals())->send();
