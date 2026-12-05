<?php

declare(strict_types=1);

namespace App\Pages;

use Aurelia\Router\CurrentRoute;

final class NotFoundPage
{
    public string $path = '';

    public function __construct(?CurrentRoute $route = null)
    {
        $this->path = $route?->path ?? '';
    }
}
