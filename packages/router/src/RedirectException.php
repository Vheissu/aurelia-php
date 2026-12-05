<?php

declare(strict_types=1);

namespace Aurelia\Router;

/**
 * Thrown to abort handling and produce a redirect response. `Aurelia::handle`
 * catches this and converts it into a Response with a Location header.
 */
final class RedirectException extends RouterException
{
    public function __construct(
        public readonly string $location,
        public readonly int $status = 302,
    ) {
        parent::__construct("Redirect to '{$location}'");
    }
}
