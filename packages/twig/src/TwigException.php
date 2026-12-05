<?php

declare(strict_types=1);

namespace Aurelia\Twig;

final class TwigException extends \RuntimeException
{
    public function __construct(
        public readonly TwigError $errorKind,
        string $message,
    ) {
        parent::__construct("AUR{$errorKind->value}: {$message}", $errorKind->value);
    }

    public static function create(TwigError $error, mixed ...$params): self
    {
        return new self($error, sprintf($error->message(), ...array_map(
            static fn (mixed $p): string => is_object($p) ? $p::class : (string) $p,
            $params,
        )));
    }
}
