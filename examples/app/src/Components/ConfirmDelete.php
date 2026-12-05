<?php

declare(strict_types=1);

namespace Examples\App\Components;

use Aurelia\Dialog\DialogController;

/**
 * Rendered inside a native <dialog open> at the end of <body> when a page
 * opens it via DialogService::open().
 */
final class ConfirmDelete
{
    public int $id = 0;
    public string $name = '';

    public function __construct(
        public readonly DialogController $controller,
    ) {
    }

    public function activate(mixed $model): void
    {
        $this->id = (int) ($model['id'] ?? 0);
        $this->name = (string) ($model['name'] ?? '');
    }
}
