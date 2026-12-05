<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

final class RuntimeHtmlException extends \RuntimeException
{
    public function __construct(
        public readonly RuntimeHtmlError $errorKind,
        string $message,
    ) {
        parent::__construct($message, $errorKind->value);
    }

    public static function create(RuntimeHtmlError $error, mixed ...$args): self
    {
        $message = $error->message();
        foreach ($args as $i => $arg) {
            $message = str_replace('{{' . $i . '}}', self::stringify($arg), $message);
        }
        return new self($error, $message);
    }

    private static function stringify(mixed $arg): string
    {
        if (is_object($arg)) {
            return $arg::class;
        }
        if (is_bool($arg)) {
            return $arg ? 'true' : 'false';
        }
        return (string) $arg;
    }
}
