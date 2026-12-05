<?php

declare(strict_types=1);

namespace Aurelia\Cli;

use Aurelia\RuntimeHtml\Aurelia;

/**
 * A project on disk: a directory with a composer.json and, for the
 * commands that boot the app, an aurelia.php returning the configured
 * Aurelia instance (or a callable that builds it).
 */
final class Project
{
    public const MANIFEST = 'aurelia-manifest.php';

    /**
     * @param array<string, mixed> $composer
     */
    public function __construct(
        public readonly string $root,
        public readonly array $composer,
    ) {
    }

    /**
     * Find the project root: the nearest directory at or above $cwd
     * containing aurelia.php, else the nearest containing composer.json.
     */
    public static function locate(string $cwd): self
    {
        $dir = $cwd;
        $fallback = null;
        while (true) {
            if (is_file($dir . '/aurelia.php')) {
                return self::fromDir($dir);
            }
            if ($fallback === null && is_file($dir . '/composer.json')) {
                $fallback = $dir;
            }
            $parent = dirname($dir);
            if ($parent === $dir) {
                break;
            }
            $dir = $parent;
        }
        if ($fallback !== null) {
            return self::fromDir($fallback);
        }
        throw new \RuntimeException("Not inside an Aurelia project (no aurelia.php or composer.json found above {$cwd}).");
    }

    private static function fromDir(string $dir): self
    {
        $composer = [];
        if (is_file($dir . '/composer.json')) {
            $composer = json_decode((string) file_get_contents($dir . '/composer.json'), true, 512, \JSON_THROW_ON_ERROR);
        }
        return new self($dir, is_array($composer) ? $composer : []);
    }

    /**
     * Boot the app: require aurelia.php and get the Aurelia instance
     * back — either returned directly or from a callable it returns.
     */
    public function boot(): Aurelia
    {
        $config = $this->root . '/aurelia.php';
        if (!is_file($config)) {
            throw new \RuntimeException("No aurelia.php found at {$this->root}. Create one that returns the configured Aurelia instance.");
        }
        $result = require $config;
        if ($result instanceof \Closure) {
            $result = $result();
        }
        if ($result instanceof \Aurelia\Aurelia) {
            return $result->inner();
        }
        if (!$result instanceof Aurelia) {
            throw new \RuntimeException("{$config} must return an Aurelia\\Aurelia or Aurelia\\RuntimeHtml\\Aurelia instance (or a callable returning one).");
        }
        return $result;
    }

    /**
     * The PSR-4 mapping to generate into: [namespace-prefix, dir].
     * Prefers a mapping whose dir is src/ or starts with src/.
     *
     * @return array{0: string, 1: string}|null
     */
    public function srcNamespace(): ?array
    {
        /** @var array<string, string|list<string>> $psr4 */
        $psr4 = $this->composer['autoload']['psr-4'] ?? [];
        $best = null;
        foreach ($psr4 as $ns => $dirs) {
            $dir = is_array($dirs) ? ($dirs[0] ?? '') : $dirs;
            $dir = rtrim($dir, '/');
            if ($dir === 'src' || str_starts_with($dir, 'src/')) {
                return [$ns, $this->root . '/' . $dir];
            }
            $best ??= [$ns, $this->root . '/' . $dir];
        }
        return $best;
    }

    public function manifestPath(): string
    {
        return $this->root . '/' . self::MANIFEST;
    }
}
