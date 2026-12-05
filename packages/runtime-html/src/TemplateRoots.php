<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Directories containing named view templates — every directory passed
 * to `Aurelia::discover()` plus `templatePaths` recorded in the manifest.
 * View engines use the list for `{% include %}`/`{% extends %}`-style
 * name resolution; the framework itself only records it.
 */
final class TemplateRoots
{
    /** @var list<string> */
    private array $dirs = [];

    public function add(string $dir): void
    {
        $dir = rtrim($dir, '/');
        if (!in_array($dir, $this->dirs, true)) {
            $this->dirs[] = $dir;
        }
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->dirs;
    }
}
