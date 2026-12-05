<?php

declare(strict_types=1);

use Aurelia\RuntimeHtml\Request;

// let the built-in server serve real files (app.css, …)
$file = __DIR__ . parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && is_file($file) && $file !== __FILE__) {
    return false;
}

$au = require dirname(__DIR__) . '/aurelia.php';
if ($au instanceof \Closure) {
    $au = $au();
}

$au->handle(Request::fromGlobals())->send();
