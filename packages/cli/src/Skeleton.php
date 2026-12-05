<?php

declare(strict_types=1);

namespace Aurelia\Cli;

/**
 * Locates the starter-app skeleton shipped with the repo (or bundled
 * inside this package when installed standalone) and copies it.
 */
final class Skeleton
{
    public static function dir(): string
    {
        foreach ([
            dirname(__DIR__, 3) . '/skeleton',   // monorepo: packages/cli/src → <repo>/skeleton
            dirname(__DIR__) . '/skeleton',       // bundled copy inside the installed package
        ] as $dir) {
            if (is_dir($dir) && is_file($dir . '/composer.json')) {
                return $dir;
            }
        }
        throw new \RuntimeException('Skeleton directory not found (expected <repo>/skeleton or a copy bundled with aurelia/cli).');
    }

    public static function skillDir(): string
    {
        return self::dir() . '/.agents/skills/aurelia-php';
    }

    /**
     * Recursively copy the skeleton into $dest (dotfiles included).
     */
    public static function copyTo(string $dest): void
    {
        self::copyDir(self::dir(), $dest);
    }

    public static function copyDir(string $src, string $dest): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        /** @var \SplFileInfo $item */
        foreach ($it as $item) {
            $target = $dest . '/' . $it->getSubPathName();
            if ($item->isDir()) {
                if (!is_dir($target) && !mkdir($target, 0755, true)) {
                    throw new \RuntimeException("Cannot create directory {$target}");
                }
            } else {
                if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) {
                    throw new \RuntimeException("Cannot create directory " . dirname($target));
                }
                copy($item->getPathname(), $target);
            }
        }
    }
}
