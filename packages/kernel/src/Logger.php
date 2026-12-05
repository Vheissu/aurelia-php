<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

/**
 * Minimal leveled logger. Messages below the configured level are dropped;
 * the rest are passed to the sink (defaults to error_log).
 */
final class Logger
{
    /** @var \Closure(LogLevel, string): void */
    private \Closure $sink;

    /**
     * @param (callable(LogLevel, string): void)|null $sink
     */
    public function __construct(
        private LogLevel $level = LogLevel::Warn,
        ?callable $sink = null,
    ) {
        $this->sink = $sink !== null ? \Closure::fromCallable($sink) : static function (LogLevel $level, string $message): void { error_log('AUR-' . $level->name . ': ' . $message); };
    }

    public function getLevel(): LogLevel
    {
        return $this->level;
    }

    public function setLevel(LogLevel $level): void
    {
        $this->level = $level;
    }

    public function log(LogLevel $level, string $message): void
    {
        if ($level->value >= $this->level->value && $this->level !== LogLevel::None) {
            ($this->sink)($level, $message);
        }
    }

    public function trace(string $message): void
    {
        $this->log(LogLevel::Trace, $message);
    }

    public function debug(string $message): void
    {
        $this->log(LogLevel::Debug, $message);
    }

    public function info(string $message): void
    {
        $this->log(LogLevel::Info, $message);
    }

    public function warn(string $message): void
    {
        $this->log(LogLevel::Warn, $message);
    }

    public function error(string $message): void
    {
        $this->log(LogLevel::Error, $message);
    }

    public function fatal(string $message): void
    {
        $this->log(LogLevel::Fatal, $message);
    }
}
