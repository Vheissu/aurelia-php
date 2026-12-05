<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

final class TemplateCompilerException extends \RuntimeException
{
    public function __construct(
        public readonly TemplateCompilerError $errorKind,
        string $message,
    ) {
        parent::__construct($message, $errorKind->value);
    }

    public static function create(TemplateCompilerError $error, mixed ...$args): self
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
