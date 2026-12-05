<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Aurelia\RuntimeHtml\TemplateRoots;
use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * Template loader for Aurelia components:
 *
 *  - inline templates (attributes/definitions carrying a `template`
 *    string) register under a synthetic `__au_inline_<hash>` name;
 *  - template names that are absolute filesystem paths load only when
 *    explicitly allowed (a discovered component's `templateFile`) or
 *    located under a search path;
 *  - everything else resolves inside the configured search paths plus
 *    the discovered `TemplateRoots` — path traversal outside them is
 *    rejected.
 */
final class AureliaLoader implements LoaderInterface
{
    /** @var array<string, Source> */
    private array $inline = [];

    /** @var list<string> */
    private array $paths = [];

    /** @var array<string, true> explicitly allowed absolute file paths */
    private array $allowedFiles = [];

    /** @var array<string, string> resolved name → absolute path cache */
    private array $pathCache = [];

    public function __construct(private readonly ?TemplateRoots $roots = null)
    {
    }

    /** Record an inline template source; returns its synthetic name. */
    public function addInline(string $source): string
    {
        $name = '__au_inline_' . sha1($source);
        if (!isset($this->inline[$name])) {
            $this->inline[$name] = new Source($source, $name);
        }
        return $name;
    }

    /** Permit an absolute-path template name (a discovered component view). */
    public function allowFile(string $path): void
    {
        $real = realpath($path);
        if (is_string($real) && is_file($real)) {
            $this->allowedFiles[$real] = true;
        }
    }

    public function addPath(string $path): void
    {
        if (!in_array($path, $this->paths, true)) {
            $this->paths[] = $path;
            $this->pathCache = [];
        }
    }

    /** @return list<string> */
    public function paths(): array
    {
        return $this->paths;
    }

    /** @return list<string> */
    private function allPaths(): array
    {
        return array_values(array_unique([...$this->paths, ...($this->roots?->all() ?? [])]));
    }

    public function getSourceContext(string $name): Source
    {
        if (isset($this->inline[$name])) {
            return $this->inline[$name];
        }
        if ($file = $this->resolvePath($name)) {
            return new Source((string) file_get_contents($file), $name, $file);
        }
        throw new \Twig\Error\LoaderError(sprintf('Template "%s" is not defined.', $name));
    }

    public function getCacheKey(string $name): string
    {
        if (isset($this->inline[$name])) {
            return $name;
        }
        if ($file = $this->resolvePath($name)) {
            return 'au:' . $file;
        }
        throw new \Twig\Error\LoaderError(sprintf('Template "%s" is not defined.', $name));
    }

    public function isFresh(string $name, int $time): bool
    {
        if (isset($this->inline[$name])) {
            return true;
        }
        $file = $this->resolvePath($name);
        if ($file === false) {
            throw new \Twig\Error\LoaderError(sprintf('Template "%s" is not defined.', $name));
        }
        return filemtime($file) <= $time;
    }

    public function exists(string $name): bool
    {
        return isset($this->inline[$name]) || $this->resolvePath($name) !== false;
    }

    private function resolvePath(string $name): string|false
    {
        if (isset($this->pathCache[$name])) {
            return $this->pathCache[$name];
        }
        $result = false;
        if ($name === '' || str_contains($name, "\0")) {
            $result = false;
        } elseif (str_starts_with($name, '/')) {
            // absolute names load only when explicitly allowed (a
            // component templateFile) or inside a search path
            $real = realpath($name);
            if ($real !== false && is_file($real)
                && (isset($this->allowedFiles[$real]) || $this->isUnderPaths($real))) {
                $result = $real;
            }
        } elseif (str_contains($name, '/')) {
            // names like 'pages/users.twig' resolve inside search
            // paths; traversal outside them is rejected
            foreach ($this->allPaths() as $dir) {
                $real = realpath($dir . '/' . $name);
                if ($real !== false && is_file($real) && $this->isInsideDir($real, $dir)) {
                    $result = $real;
                    break;
                }
            }
        } else {
            // bare names ('user-card.twig') search every path
            if ($name === '.' || $name === '..') {
                $result = false;
            } else {
                foreach ($this->allPaths() as $dir) {
                    $found = $this->findIn($dir, $name);
                    if ($found !== null) {
                        $result = $found;
                        break;
                    }
                }
            }
        }
        // cache hits only — a miss must not stick if roots grow later
        if ($result !== false) {
            $this->pathCache[$name] = $result;
        }
        return $result;
    }

    private function isUnderPaths(string $real): bool
    {
        foreach ($this->allPaths() as $dir) {
            if ($this->isInsideDir($real, $dir)) {
                return true;
            }
        }
        return false;
    }

    private function isInsideDir(string $real, string $dir): bool
    {
        $root = realpath($dir);
        return is_string($root)
            && str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
    }

    /**
     * Bare template names match files anywhere under a search path so
     * class-adjacent views (`src/pages/user-card.html.twig`) resolve by
     * filename alone.
     */
    private function findIn(string $dir, string $name): ?string
    {
        if (is_file($dir . '/' . $name)) {
            return $dir . '/' . $name;
        }
        foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
            $hit = $this->findIn($sub, $name);
            if ($hit !== null) {
                return $hit;
            }
        }
        return null;
    }
}
