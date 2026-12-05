<?php

declare(strict_types=1);

namespace Aurelia\Router;

/**
 * Thrown when a `canLoad` hook returns `false`; converted by
 * `Aurelia::handle` into a 403 response.
 */
final class NavigationDeniedException extends RouterException
{
    public function __construct(string $component = '')
    {
        parent::__construct($component === ''
            ? 'Navigation denied by canLoad'
            : "Navigation to '{$component}' denied by canLoad");
    }
}
