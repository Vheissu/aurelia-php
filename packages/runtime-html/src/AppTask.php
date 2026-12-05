<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;

/**
 * Synchronous app lifecycle task, resolved at the matching `Aurelia`
 * phase. Registered via `AppTask::creating(fn)` / `::hydrating(fn)` /
 * `::activating(fn)` / `::activated(fn)` / `::deactivating(fn)` or plain
 * `aurelia->register(new AppTask('activating', $fn))`.
 */
final class AppTask
{
    /**
     * @param 'creating'|'hydrating'|'activating'|'activated'|'deactivating' $hook
     * @param callable(Container): void $run
     */
    public function __construct(
        public readonly string $hook,
        private readonly mixed $run,
    ) {
    }

    public function invoke(Container $container): void
    {
        ($this->run)($container);
    }

    /**
     * Register this task into a container so `getAll(AppTask::class)`
     * finds it.
     */
    public function register(Container $container): void
    {
        Registration::instance(AppTask::class, $this)->register($container);
    }

    public static function creating(callable $run): self
    {
        return new self('creating', $run);
    }

    public static function hydrating(callable $run): self
    {
        return new self('hydrating', $run);
    }

    public static function activating(callable $run): self
    {
        return new self('activating', $run);
    }

    public static function activated(callable $run): self
    {
        return new self('activated', $run);
    }

    public static function deactivating(callable $run): self
    {
        return new self('deactivating', $run);
    }
}
