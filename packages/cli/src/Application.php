<?php

declare(strict_types=1);

namespace Aurelia\Cli;

use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\Discovery;
use Aurelia\Router\RouteConfig;
use Aurelia\Router\RouteConfigContext;
use Aurelia\Router\RouteMetadata;
use Aurelia\Router\RouterOptions;
use Aurelia\TemplateCompiler\ElementComponentDefinition;

/**
 * `aurelia` command line entry point. Plain argv dispatch — no console
 * framework. All commands write files relative to the located project
 * (aurelia.php / composer.json at or above the cwd).
 */
final class Application
{
    private const array BOOL_FLAGS = ['html' => true, 'help' => true];

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        $args = array_slice($argv, 1);
        $command = array_shift($args) ?? 'help';
        [$pos, $opt] = $this->parseArgs($args);

        try {
            return match ($command) {
                'new' => $this->cmdNew($pos, $opt),
                'make:component' => $this->cmdMake($pos, $opt, 'component'),
                'make:page' => $this->cmdMake($pos, $opt, 'page'),
                'make:attribute' => $this->cmdMake($pos, $opt, 'attribute'),
                'make:template-controller' => $this->cmdMake($pos, $opt, 'templateController'),
                'make:value-converter' => $this->cmdMake($pos, $opt, 'valueConverter'),
                'make:binding-behavior' => $this->cmdMake($pos, $opt, 'bindingBehavior'),
                'serve' => $this->cmdServe($opt),
                'routes' => $this->cmdRoutes(),
                'optimize' => $this->cmdOptimize(),
                'optimize:clear' => $this->cmdOptimizeClear(),
                'skills:install' => $this->cmdSkillsInstall($opt),
                'help', '--help', '-h' => $this->cmdHelp(),
                default => $this->unknown($command),
            };
        } catch (\Throwable $e) {
            fwrite(STDERR, "Error: {$e->getMessage()}\n");
            return 1;
        }
    }

    /**
     * @param list<string> $args
     * @return array{0: list<string>, 1: array<string, string|true>}
     */
    private function parseArgs(array $args): array
    {
        $pos = [];
        $opt = [];
        $count = count($args);
        for ($i = 0; $i < $count; $i++) {
            $arg = $args[$i];
            if (str_starts_with($arg, '--')) {
                $kv = explode('=', substr($arg, 2), 2);
                if (count($kv) === 2) {
                    $opt[$kv[0]] = $kv[1];
                } elseif (isset(self::BOOL_FLAGS[$kv[0]])) {
                    // boolean flags never consume the following arg
                    $opt[$kv[0]] = true;
                } elseif ($i + 1 < $count && !str_starts_with($args[$i + 1], '--')) {
                    // --key value form (positional args precede options)
                    $opt[$kv[0]] = $args[++$i];
                } else {
                    $opt[$kv[0]] = true;
                }
            } else {
                $pos[] = $arg;
            }
        }
        return [$pos, $opt];
    }

    /**
     * @param list<string> $pos
     * @param array<string, string|true> $opt
     */
    private function cmdNew(array $pos, array $opt): int
    {
        $dest = $pos[0] ?? null;
        if ($dest === null) {
            throw new \RuntimeException('Usage: aurelia new <dir> [--local=<path-to-repo>]');
        }
        if (is_dir($dest) && (glob($dest . '/*') ?: []) !== []) {
            throw new \RuntimeException("{$dest} exists and is not empty.");
        }
        Skeleton::copyTo($dest);

        if (isset($opt['local'])) {
            $local = rtrim((string) $opt['local'], '/');
            $this->patchRepositories($dest . '/composer.json', $local);
        }

        echo "Created {$dest}\n";
        echo "Next: cd {$dest} && composer install\n";
        return 0;
    }

    private function patchRepositories(string $composerFile, string $local): void
    {
        /** @var array<string, mixed> $json */
        $json = json_decode((string) file_get_contents($composerFile), true, 512, \JSON_THROW_ON_ERROR);
        $versions = [];
        foreach (glob($local . '/packages/*/composer.json') ?: [] as $pkgFile) {
            /** @var array{name?: string} $pkg */
            $pkg = json_decode((string) file_get_contents($pkgFile), true);
            if (isset($pkg['name'])) {
                $versions[$pkg['name']] = '1.0.0';
            }
        }
        $json['repositories'] = [[
            'type' => 'path',
            'url' => $local . '/packages/*',
            'options' => ['versions' => $versions, 'symlink' => true],
        ]];
        file_put_contents($composerFile, json_encode($json, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES) . "\n");
    }

    /**
     * @param list<string> $pos
     * @param array<string, string|true> $opt
     */
    private function cmdMake(array $pos, array $opt, string $kind): int
    {
        $name = $pos[0] ?? null;
        if ($name === null) {
            $usage = strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $kind));
            throw new \RuntimeException("Usage: aurelia make:{$usage} <Name> [--route=<path>] [--html]");
        }
        $project = Project::locate(self::cwd());
        $gen = new Generator($project);
        $route = isset($opt['route']) ? (string) $opt['route'] : null;
        $result = match ($kind) {
            'component', 'page' => $gen->{$kind}($name, $route, isset($opt['html'])),
            default => $gen->{$kind}($name, $route),
        };
        foreach ($result['files'] as $file) {
            echo 'created ' . $this->relative($project->root, $file) . "\n";
        }
        if ($result['hint'] !== null) {
            echo $result['hint'] . "\n";
        }
        return 0;
    }

    /**
     * @param array<string, string|true> $opt
     */
    private function cmdServe(array $opt): int
    {
        $host = isset($opt['host']) ? (string) $opt['host'] : '127.0.0.1';
        $port = isset($opt['port']) ? (string) $opt['port'] : '8000';
        $docroot = self::cwd() . '/public';
        $cmd = self::serveCommand($host, $port, $docroot);
        echo "Serving {$docroot} on http://{$host}:{$port}  (Ctrl+C to stop)\n";
        passthru($cmd, $code);
        return $code;
    }

    public static function serveCommand(string $host, string $port, string $docroot): string
    {
        $router = file_exists($docroot . '/index.php') ? ' ' . escapeshellarg($docroot . '/index.php') : '';
        return 'php -S ' . escapeshellarg("{$host}:{$port}") . ' -t ' . escapeshellarg($docroot) . $router;
    }

    private function cmdRoutes(): int
    {
        $project = Project::locate(self::cwd());
        $au = $project->boot();
        $component = $au->rootComponent();
        if ($component === null) {
            throw new \RuntimeException('aurelia.php does not configure an app (no root component set via $au->app(...)).');
        }
        $def = RouteMetadata::definitionFor($component);
        if ($def === null) {
            throw new \RuntimeException('Root component is not resolvable to an element definition.');
        }
        $options = $au->container->has(RouterOptions::class, true)
            ? $au->container->get(RouterOptions::class)
            : new RouterOptions();
        $config = RouteMetadata::getRouteConfig($def) ?? RouteConfig::create('', $def);
        $ctx = new RouteConfigContext(null, $def, $config, $au->container, $options);

        $rows = [];
        $this->routeRows($ctx, '', $rows, $au, $options);

        $width = 0;
        foreach ($rows as $r) {
            $width = max($width, strlen($r[0]));
        }
        foreach ($rows as [$path, $comp, $title, $id, $redirect]) {
            $line = str_pad($path, $width + 2) . $comp;
            if ($redirect !== null) {
                $line .= '  → ' . $redirect;
            }
            if ($title !== '') {
                $line .= "  ({$title})";
            }
            echo $line . "\n";
        }
        echo count($rows) . ' route(s)' . "\n";
        return 0;
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4: ?string}> $rows
     */
    private function routeRows(RouteConfigContext $ctx, string $prefix, array &$rows, Aurelia $au, RouterOptions $options): void
    {
        foreach ($ctx->childRoutes as $rc) {
            foreach ($rc->paths() as $p) {
                $full = '/' . trim($prefix . '/' . trim($p, '/'), '/');
                $component = $rc->component;
                $name = match (true) {
                    $component instanceof ElementComponentDefinition => $component->name,
                    is_string($component) => $component,
                    is_object($component) => $component::class,
                    default => '-',
                };
                $rows[] = [$full === '/' && $prefix !== '' ? $prefix : $full, $name, is_string($rc->title) ? $rc->title : '', $rc->id, $rc->redirectTo];

                $def = $component !== null ? RouteMetadata::definitionFor($component) : null;
                if ($def !== null && $rc->routes !== []) {
                    $childCtx = new RouteConfigContext($ctx, $def, $rc, $au->container, $options);
                    $this->routeRows($childCtx, $full, $rows, $au, $options);
                }
            }
        }
    }

    private function cmdOptimize(): int
    {
        $project = Project::locate(self::cwd());
        $au = $project->boot();
        $data = $au->manifestData();
        if ($data['classes'] === [] && $data['templateOnly'] === []) {
            // aurelia.php may rely on useManifest() or not call discover():
            // scan the autoloaded src directory instead
            $src = $project->srcNamespace();
            if ($src !== null && is_dir($src[1])) {
                $data = $au->discover($src[1], $src[0]);
            }
        }
        if ($data['classes'] === [] && $data['templateOnly'] === []) {
            throw new \RuntimeException('Nothing discovered — call $au->discover($dir, $ns) in aurelia.php.');
        }
        file_put_contents($project->manifestPath(), Discovery::buildManifestFile($data));
        echo 'Wrote ' . $this->relative($project->root, $project->manifestPath())
            . '  (' . count($data['classes']) . ' classes, ' . count($data['templateOnly']) . ' template-only elements)' . "\n";
        return 0;
    }

    private function cmdOptimizeClear(): int
    {
        $project = Project::locate(self::cwd());
        if (is_file($project->manifestPath())) {
            unlink($project->manifestPath());
            echo 'Removed ' . $this->relative($project->root, $project->manifestPath()) . "\n";
        } else {
            echo 'Nothing to remove' . "\n";
        }
        return 0;
    }

    /**
     * @param array<string, string|true> $opt
     */
    private function cmdSkillsInstall(array $opt): int
    {
        $agent = isset($opt['agent']) ? (string) $opt['agent'] : 'all';
        $skill = Skeleton::skillDir();
        if (!is_dir($skill)) {
            throw new \RuntimeException("Skill directory missing at {$skill}");
        }
        $cwd = self::cwd();
        $targets = match ($agent) {
            'claude' => [['dir', '.claude/skills/aurelia-php']],
            'codex' => [['dir', '.agents/skills/aurelia-php']],
            'devin' => [['dir', '.devin/skills/aurelia-php']],
            'cursor' => [['mdc', '.cursor/rules/aurelia-php.mdc']],
            'all' => [
                ['dir', '.claude/skills/aurelia-php'],
                ['dir', '.agents/skills/aurelia-php'],
                ['dir', '.devin/skills/aurelia-php'],
                ['mdc', '.cursor/rules/aurelia-php.mdc'],
            ],
            default => throw new \RuntimeException("Unknown agent '{$agent}' (expected claude|codex|cursor|devin|all)"),
        };
        foreach ($targets as [$kind, $rel]) {
            if ($kind === 'dir') {
                Skeleton::copyDir($skill, $cwd . '/' . $rel);
            } else {
                $this->writeCursorRule($skill . '/SKILL.md', $cwd . '/' . $rel);
            }
            echo "Installed {$rel}\n";
        }
        return 0;
    }

    private function writeCursorRule(string $skillFile, string $target): void
    {
        $body = is_file($skillFile) ? (string) file_get_contents($skillFile) : '';
        // strip skill frontmatter, emit cursor .mdc frontmatter
        $body = (string) preg_replace('/\A---\n.*?\n---\n*/s', '', $body);
        $mdc = "---\ndescription: Aurelia PHP\nalwaysApply: true\n---\n" . $body;
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) {
            throw new \RuntimeException('Cannot create directory ' . dirname($target));
        }
        file_put_contents($target, $mdc);
    }

    private static function cwd(): string
    {
        $cwd = getcwd();
        if ($cwd === false) {
            throw new \RuntimeException('Cannot determine the current working directory.');
        }
        return $cwd;
    }

    private function relative(string $root, string $path): string
    {
        return str_starts_with($path, $root . '/') ? substr($path, strlen($root) + 1) : $path;
    }

    private function unknown(string $command): int
    {
        fwrite(STDERR, "Unknown command '{$command}'\n\n");
        $this->cmdHelp();
        return 1;
    }

    private function cmdHelp(): int
    {
        echo <<<TXT
        aurelia — Aurelia PHP command line

          new <dir> [--local=<path>]   Scaffold a new app from the skeleton
          make:component <Name> [--route=<path>] [--html]   Component class + view in src/Components (.html.twig default)
          make:page <Name> [--route=<path>] [--html]        Routable page in src/Pages (.html.twig default)
          make:attribute <Name>                       Custom attribute in src/Attributes
          make:template-controller <Name>             Template controller in src/Attributes
          make:value-converter <Name>                 Value converter in src/ValueConverters
          make:binding-behavior <Name>                Binding behavior in src/BindingBehaviors
          serve [--host=127.0.0.1] [--port=8000]      php -S on public/
          routes                                      Print the app's route table
          optimize                                    Write aurelia-manifest.php (skip discovery in prod)
          optimize:clear                              Remove the manifest
          skills:install [--agent=claude|codex|cursor|devin|all]

        Commands that boot the app use aurelia.php at the project root, which
        must return the configured Aurelia instance (or a callable returning it).

        TXT;
        return 0;
    }
}
