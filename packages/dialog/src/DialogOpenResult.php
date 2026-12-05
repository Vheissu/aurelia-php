<?php

declare(strict_types=1);

namespace Aurelia\Dialog;



/**
 * The synchronous result of `DialogService::open()`. Since there is no
 * client runtime, the result reports whether the dialog will render into
 * the response rather than settling on a later close.
 */
final class DialogOpenResult
{
    private function __construct(
        public readonly bool $opened,
        public readonly bool $wasCancelled,
        public readonly string $status,
        public readonly mixed $value,
        public readonly DialogController $controller,
    ) {
    }

    public static function opened(DialogController $controller): self
    {
        return new self(true, false, $controller->status, $controller->value, $controller);
    }

    public static function cancelled(DialogController $controller, mixed $value = null): self
    {
        return new self(false, true, 'cancel', $value, $controller);
    }

    /** Closed via ok()/error() before render — not a cancellation. */
    public static function closed(DialogController $controller): self
    {
        return new self(false, false, $controller->status, $controller->value, $controller);
    }
}
