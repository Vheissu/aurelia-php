<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer;

final class Parameter
{
    public function __construct(
        public readonly string $name,
        public readonly bool $isOptional,
        public readonly bool $isStar,
        public readonly ?string $pattern,
    ) {
    }

    public function satisfiesPattern(string $value): bool
    {
        if ($this->pattern === null) {
            return true;
        }
        return preg_match(self::toRegex($this->pattern), $value) === 1;
    }

    private static function toRegex(string $pattern): string
    {
        // port of `new RegExp(constraint)` — the constraint is a raw JS
        // regex body; PHP needs a delimiter, so pick one that can't
        // collide with the (already brace-escaped) route syntax.
        return '~' . str_replace('~', '\\~', $pattern) . '~';
    }
}
