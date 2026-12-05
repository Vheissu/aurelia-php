<?php

declare(strict_types=1);

namespace Aurelia\Twig;

/**
 * Options for the Twig view engine. `cache` is null or a writable
 * directory path; `paths` are extra template lookup directories;
 * `extensions` are Twig extension objects or classes (instantiated via
 * the root container).
 */
final class TwigOptions
{
    /** @var string|null */
    public ?string $cache = null;

    public bool $debug = false;

    public bool $autoReload = true;

    /** @var list<string> */
    public array $paths = [];

    /** @var list<object|class-string> */
    public array $extensions = [];
}
