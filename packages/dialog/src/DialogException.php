<?php

declare(strict_types=1);

namespace Aurelia\Dialog;



final class DialogException extends \RuntimeException
{
    private const MESSAGES = [
        DialogError::SettingsInvalid->value => 'Dialog settings must contain a component or a template.',
        DialogError::NoRenderer->value => 'Dialog settings contain no renderer.',
        DialogError::HostNotFound->value => 'Dialog host element "{{0}}" was not found in the document.',
    ];

    public function __construct(
        public readonly DialogError $errorCode,
        string $message,
    ) {
        parent::__construct("AUR{$errorCode->value}: {$message}", $errorCode->value);
    }

    public static function create(DialogError $error, mixed ...$details): self
    {
        $message = self::MESSAGES[$error->value];
        foreach ($details as $i => $d) {
            $message = str_replace('{{' . $i . '}}', (string) $d, $message);
        }
        return new self($error, $message);
    }
}
