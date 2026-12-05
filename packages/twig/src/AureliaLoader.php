<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * Template loader for Aurelia components:
 *
 *  - inline templates (attributes/definitions carrying a `template`
 *    string) register under a synthetic `__au_inline_<hash>` name;
 *  - template names that are absolute filesystem paths load directly —
 *    discovered views are stored on the definition as absolute paths,
 *    so `.twig` siblings always load even when the file lives outside
 *    every configured search path;
 *  - everything else falls through to a chain loader over the
 *    configured search paths (FilesystemLoader semantics).
 */
final class AureliaLoader implements LoaderInterface
{
    /** @var array<string, Source> */
    private array $inline = [];

    /** @var list<string> */
    private array $paths = [];

    /** @var array<string, string> resolved name → absolute path cache */
    /** @var array<string, string|false> */
    private array $pathCache = [];

    /** Record an inline template source; returns its synthetic name. */
    public function addInline(string $source): string
    {
        $name = '__au_inline_' . sha1($source);
        if (!isset($this->inline[$name])) {
            $this->inline[$name] = new Source($source, $name);
        }
        return $name;
    }

    public function addPath(string $path): void
    {
        if (!in_array($path, $this->paths, true)) {
            $this->paths[] = $path;
        }
    }

    /** @return list<string> */
    public function paths(): array
    {
        return $this->paths;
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
        if (str_starts_with($name, '/') || str_starts_with($name, '@')) {
            $result = is_file($name) ? $name : false;
        } elseif (str_contains($name, '/')) {
            // names like 'pages/users.twig' resolve inside search paths
            foreach ($this->paths as $dir) {
                $file = $dir . '/' . $name;
                if (is_file($file)) {
                    $result = $file;
                    break;
                }
            }
        } else {
            // bare names ('user-card.twig') search every path
            foreach ($this->paths as $dir) {
                $found = $this->findIn($dir, $name);
                if ($found !== null) {
                    $result = $found;
                    break;
                }
            }
        }
        return $this->pathCache[$name] = $result;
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
