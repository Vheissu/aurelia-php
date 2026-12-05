<?php

declare(strict_types=1);

namespace Aurelia\Dialog;



/**
 * The controller associated with every opened dialog. Registered in the
 * dialog's own container, so components get it by constructor injection.
 *
 * `ok()`/`cancel()`/`error()` mark the dialog closed; a dialog closed
 * before render (e.g. inside `activate()`) produces no markup.
 */
final class DialogController
{
    public bool $closed = false;
    public string $status = 'open';
    public mixed $value = null;

    public function __construct(
        public readonly DialogSettings $settings,
        public readonly mixed $model = null,
    ) {
    }

    public function ok(mixed $value = null): void
    {
        $this->finish('ok', $value);
    }

    public function cancel(mixed $value = null): void
    {
        $this->finish('cancel', $value);
    }

    public function error(mixed $value = null): void
    {
        $this->finish('error', $value);
    }

    private function finish(string $status, mixed $value): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        $this->status = $status;
        $this->value = $value;
    }
}
