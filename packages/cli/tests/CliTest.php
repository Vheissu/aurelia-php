<?php

declare(strict_types=1);

namespace Aurelia\Cli\Tests;

use Aurelia\Cli\Application;
use Aurelia\Cli\Skeleton;
use Aurelia\RuntimeHtml\Aurelia;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CliTest extends TestCase
{
    private string $dir;
    private string $cwd;
    private string $ns = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/aurelia-cli-' . uniqid();
        mkdir($this->dir, 0755, true);
        $this->cwd = getcwd();
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        $this->rmrf($this->dir);
    }

    private function rmrf(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    /** @return array{0: int, 1: string} */
    private function cli(string ...$args): array
    {
        ob_start();
        try {
            $code = (new Application())->run(['aurelia', ...$args]);
        } finally {
            $out = (string) ob_get_clean();
        }
        return [$code, $out];
    }

    private function writeProject(array $extraFiles = []): void
    {
        file_put_contents($this->dir . '/composer.json', json_encode([
            'name' => 'tmp/app',
            'autoload' => ['psr-4' => ['App\\' => 'src/']],
        ], \JSON_PRETTY_PRINT));
        foreach ($extraFiles as $path => $contents) {
            $full = $this->dir . '/' . $path;
            if (!is_dir(dirname($full))) {
                mkdir(dirname($full), 0755, true);
            }
            file_put_contents($full, $contents);
        }
    }

    /**
     * A minimal bootable app inside the temp dir: aurelia.php loads the
     * monorepo autoload plus its own src files, then discovers them.
     */
    private function writeBootableProject(): void
    {
        $repo = dirname(__DIR__, 3);
        $ns = 'Tmp' . substr(md5($this->dir), 0, 6);
        $this->ns = $ns;
        $this->writeProject([
            'aurelia.php' => <<<PHP
                <?php
                use Aurelia\\RuntimeHtml\\Aurelia;
                use Aurelia\\Router\\RouterConfiguration;
                require '{$repo}/vendor/autoload.php';
                foreach (glob(__DIR__ . '/src/*.php') as \$f) {
                    require_once \$f;
                }
                \$au = new Aurelia();
                \$au->register(RouterConfiguration::customize([]));
                \$m = __DIR__ . '/aurelia-manifest.php';
                is_file(\$m) ? \$au->useManifest(\$m) : \$au->discover(__DIR__ . '/src', '{$ns}\\\\');
                \$au->app({$ns}\\MyApp::class, '<!doctype html><html><body><my-app></my-app></body></html>');
                return \$au;
                PHP,
            'src/MyApp.php' => <<<PHP
                <?php
                declare(strict_types=1);
                namespace {$ns};
                use Aurelia\Router\Route;
                #[Route(path: '', routes: [
                    ['path' => '', 'component' => {$ns}\HomePage::class, 'title' => 'Home'],
                    ['path' => 'users', 'component' => {$ns}\UsersPage::class, 'title' => 'Users'],
                    ['path' => 'users/:id', 'component' => {$ns}\UserDetailPage::class, 'id' => 'user'],
                ], fallback: {$ns}\NotFoundPage::class)]
                final class MyApp {}
                PHP,
            'src/HomePage.php' => <<<PHP
                <?php
                declare(strict_types=1);
                namespace {$ns};
                final class HomePage {}
                PHP,
            'src/home-page.html' => "<h1>Home</h1>\n",
            'src/UsersPage.php' => <<<PHP
                <?php
                declare(strict_types=1);
                namespace {$ns};
                final class UsersPage {}
                PHP,
            'src/users-page.html' => "<h1>Users</h1>\n",
            'src/UserDetailPage.php' => <<<PHP
                <?php
                declare(strict_types=1);
                namespace {$ns};
                final class UserDetailPage { public int \$id = 0; }
                PHP,
            'src/user-detail-page.html' => "<h1>User</h1>\n",
            'src/NotFoundPage.php' => <<<PHP
                <?php
                declare(strict_types=1);
                namespace {$ns};
                final class NotFoundPage {}
                PHP,
            'src/not-found-page.html' => "<h1>404</h1>\n",
            'src/ShoutValueConverter.php' => <<<PHP
                <?php
                declare(strict_types=1);
                namespace {$ns};
                final class ShoutValueConverter
                {
                    public function toView(mixed \$v): string { return (string) \$v; }
                }
                PHP,
            'src/my-app.html' => "<au-viewport></au-viewport>\n",
        ]);
    }

    #[Test]
    public function new_creates_skeleton_files(): void
    {
        $dest = $this->dir . '/app';
        [$code, $out] = $this->cli('new', $dest);
        $this->assertSame(0, $code);
        $this->assertFileExists($dest . '/composer.json');
        $this->assertFileExists($dest . '/aurelia.php');
        $this->assertFileExists($dest . '/index.html');
        $this->assertFileExists($dest . '/public/index.php');
        $this->assertFileExists($dest . '/src/MyApp.php');
        $this->assertFileExists($dest . '/src/my-app.html.twig');
        $this->assertFileExists($dest . '/tests/AppTest.php');
        $this->assertStringContainsString('composer install', $out);
    }

    #[Test]
    public function new_local_patches_composer_repositories(): void
    {
        $dest = $this->dir . '/app';
        $repo = dirname(__DIR__, 3);
        [$code] = $this->cli('new', $dest, "--local={$repo}");
        $this->assertSame(0, $code);
        $json = json_decode((string) file_get_contents($dest . '/composer.json'), true);
        $this->assertSame('path', $json['repositories'][0]['type']);
        $this->assertSame($repo . '/packages/*', $json['repositories'][0]['url']);
        $this->assertArrayHasKey('aurelia/kernel', $json['repositories'][0]['options']['versions']);
        $this->assertArrayHasKey('aurelia/cli', $json['repositories'][0]['options']['versions']);
    }

    #[Test]
    public function new_refuses_non_empty_dir(): void
    {
        $dest = $this->dir . '/app';
        mkdir($dest);
        file_put_contents($dest . '/x', 'x');
        [$code] = $this->cli('new', $dest);
        $this->assertSame(1, $code);
    }

    #[Test]
    public function make_component_writes_convention_files(): void
    {
        $this->writeProject();
        chdir($this->dir);
        [$code, $out] = $this->cli('make:component', 'UserCard');
        $this->assertSame(0, $code);
        $php = $this->dir . '/src/Components/UserCard.php';
        $this->assertFileExists($php);
        $this->assertFileExists($this->dir . '/src/Components/user-card.html.twig');
        $src = (string) file_get_contents($php);
        $this->assertStringContainsString('namespace App\Components;', $src);
        $this->assertStringContainsString('final class UserCard', $src);
        $this->assertStringContainsString('#[Bindable]', $src);
        $this->assertStringNotContainsString('CustomElement', $src);
        $this->assertStringContainsString('src/Components/UserCard.php', $out);
    }

    #[Test]
    public function make_component_with_route_adds_attribute_and_hint(): void
    {
        $this->writeProject();
        chdir($this->dir);
        [$code, $out] = $this->cli('make:component', 'UserCard', '--route=cards');
        $this->assertSame(0, $code);
        $src = (string) file_get_contents($this->dir . '/src/Components/UserCard.php');
        $this->assertStringContainsString("#[Route(path: 'cards')]", $src);
        $this->assertStringContainsString('use Aurelia\Router\Route;', $src);
        $this->assertStringContainsString('routes', $out);
        $this->assertStringContainsString('UserCard::class', $out);
    }

    #[Test]
    public function make_page_writes_pages_dir_with_route(): void
    {
        $this->writeProject();
        chdir($this->dir);
        [$code] = $this->cli('make:page', 'About', '--route=about');
        $this->assertSame(0, $code);
        $php = $this->dir . '/src/Pages/About.php';
        $this->assertFileExists($php);
        $this->assertFileExists($this->dir . '/src/Pages/about.html.twig');
        $src = (string) file_get_contents($php);
        $this->assertStringContainsString('namespace App\Pages;', $src);
        $this->assertStringContainsString("#[Route(path: 'about')]", $src);
    }

    #[Test]
    public function make_component_html_flag_writes_aurelia_template(): void
    {
        $this->writeProject();
        chdir($this->dir);
        [$code] = $this->cli('make:component', 'Badge', '--html');
        $this->assertSame(0, $code);
        $this->assertFileExists($this->dir . '/src/Components/badge.html');
        $this->assertFileDoesNotExist($this->dir . '/src/Components/badge.html.twig');
    }

    #[Test]
    public function make_component_html_flag_before_name_still_works(): void
    {
        $this->writeProject();
        chdir($this->dir);
        // --html is a boolean flag: it must not swallow the name arg
        [$code] = $this->cli('make:component', '--html', 'BadgeBefore');
        $this->assertSame(0, $code);
        $this->assertFileExists($this->dir . '/src/Components/badge-before.html');
        $this->assertFileExists($this->dir . '/src/Components/BadgeBefore.php');
    }

    #[Test]
    public function make_usage_error_shows_kebab_subcommand(): void
    {
        $this->writeProject();
        chdir($this->dir);
        // the usage text must name the CLI subcommand (kebab), not the
        // generator method name (camel)
        $m = new \ReflectionMethod(Application::class, 'cmdMake');
        try {
            $m->invoke(new Application(), [], [], 'templateController');
            $this->fail('expected usage error');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('make:template-controller', $e->getMessage());
            $this->assertStringNotContainsString('make:templateController', $e->getMessage());
        }
    }

    #[Test]
    public function make_resource_kinds_use_suffix_conventions(): void
    {
        $this->writeProject();
        chdir($this->dir);
        $this->cli('make:attribute', 'focus');
        $this->cli('make:template-controller', 'gated');
        $this->cli('make:value-converter', 'shout');
        $this->cli('make:binding-behavior', 'hold');
        $this->assertFileExists($this->dir . '/src/Attributes/FocusCustomAttribute.php');
        $this->assertFileExists($this->dir . '/src/Attributes/GatedTemplateController.php');
        $this->assertFileExists($this->dir . '/src/ValueConverters/ShoutValueConverter.php');
        $this->assertFileExists($this->dir . '/src/BindingBehaviors/HoldBindingBehavior.php');
        $vc = (string) file_get_contents($this->dir . '/src/ValueConverters/ShoutValueConverter.php');
        $this->assertStringContainsString('function toView', $vc);
        $this->assertStringNotContainsString('ValueConverter(', $vc);
        $tc = (string) file_get_contents($this->dir . '/src/Attributes/GatedTemplateController.php');
        $this->assertStringNotContainsString('CustomAttribute(', $tc);
    }

    #[Test]
    public function options_accept_space_separated_values(): void
    {
        $this->writeProject();
        chdir($this->dir);
        // `--route about` (space) must parse like `--route=about`
        [$code] = $this->cli('make:page', 'About', '--route', 'about');
        $this->assertSame(0, $code);
        $src = (string) file_get_contents($this->dir . '/src/Pages/About.php');
        $this->assertStringContainsString("#[Route(path: 'about')]", $src);
    }

    #[Test]
    public function make_does_not_double_suffix(): void
    {
        $this->writeProject();
        chdir($this->dir);
        $this->cli('make:value-converter', 'ShoutValueConverter');
        $this->assertFileExists($this->dir . '/src/ValueConverters/ShoutValueConverter.php');
    }

    #[Test]
    public function make_refuses_existing_file(): void
    {
        $this->writeProject();
        chdir($this->dir);
        $this->cli('make:component', 'UserCard');
        [$code] = $this->cli('make:component', 'UserCard');
        $this->assertSame(1, $code);
    }

    #[Test]
    public function routes_prints_route_table(): void
    {
        $this->writeBootableProject();
        chdir($this->dir);
        [$code, $out] = $this->cli('routes');
        $this->assertSame(0, $code);
        $this->assertStringContainsString('users', $out);
        $this->assertStringContainsString('users/:id', $out);
        $this->assertStringContainsString($this->ns . '\\UsersPage', $out);
        $this->assertStringContainsString('(Users)', $out);
        $this->assertStringContainsString('route(s)', $out);
    }

    #[Test]
    public function optimize_writes_manifest_and_clear_removes_it(): void
    {
        $this->writeBootableProject();
        chdir($this->dir);
        [$code, $out] = $this->cli('optimize');
        $this->assertSame(0, $code);
        $manifest = $this->dir . '/aurelia-manifest.php';
        $this->assertFileExists($manifest);
        $this->assertStringContainsString('classes', $out);
        $data = require $manifest;
        $this->assertContains($this->ns . '\\MyApp', $data['classes']);
        $this->assertContains($this->ns . '\\ShoutValueConverter', $data['classes']);

        // manifest round-trip: a fresh boot consumes it without scanning
        $au = require $this->dir . '/aurelia.php';
        $this->assertInstanceOf(Aurelia::class, $au);

        [$code, $out] = $this->cli('optimize:clear');
        $this->assertSame(0, $code);
        $this->assertFileDoesNotExist($manifest);
    }

    #[Test]
    public function optimize_fails_when_nothing_discoverable(): void
    {
        $this->writeProject(['aurelia.php' => <<<'PHP'
            <?php
            use Aurelia\RuntimeHtml\Aurelia;
            return new Aurelia();
            PHP]);
        mkdir($this->dir . '/src', 0755, true);
        chdir($this->dir);
        [$code] = $this->cli('optimize');
        $this->assertSame(1, $code);
    }

    #[Test]
    public function skills_install_copies_all_agent_dirs(): void
    {
        chdir($this->dir);
        [$code, $out] = $this->cli('skills:install', '--agent=all');
        $this->assertSame(0, $code);
        $this->assertFileExists($this->dir . '/.claude/skills/aurelia-php/SKILL.md');
        $this->assertFileExists($this->dir . '/.agents/skills/aurelia-php/SKILL.md');
        $this->assertFileExists($this->dir . '/.devin/skills/aurelia-php/SKILL.md');
        $mdc = $this->dir . '/.cursor/rules/aurelia-php.mdc';
        $this->assertFileExists($mdc);
        $this->assertStringContainsString('alwaysApply: true', (string) file_get_contents($mdc));
        $this->assertFileExists($this->dir . '/.claude/skills/aurelia-php/references/cli.md');
    }

    #[Test]
    public function skills_install_single_agent(): void
    {
        chdir($this->dir);
        [$code] = $this->cli('skills:install', '--agent=claude');
        $this->assertSame(0, $code);
        $this->assertFileExists($this->dir . '/.claude/skills/aurelia-php/SKILL.md');
        $this->assertFileDoesNotExist($this->dir . '/.devin/skills/aurelia-php/SKILL.md');
    }

    #[Test]
    public function skills_install_rejects_unknown_agent(): void
    {
        chdir($this->dir);
        [$code] = $this->cli('skills:install', '--agent=vim');
        $this->assertSame(1, $code);
    }

    #[Test]
    public function serve_command_builds_php_s_invocation(): void
    {
        $docroot = $this->dir . '/public';
        mkdir($docroot);
        $cmd = Application::serveCommand('127.0.0.1', '8091', $docroot);
        $this->assertStringContainsString('php -S', $cmd);
        $this->assertStringContainsString('127.0.0.1:8091', $cmd);
        $this->assertStringContainsString('-t', $cmd);
        $this->assertStringNotContainsString('index.php', $cmd);
        file_put_contents($docroot . '/index.php', '<?php');
        $cmd = Application::serveCommand('127.0.0.1', '8091', $docroot);
        $this->assertStringContainsString('index.php', $cmd);
    }

    #[Test]
    public function help_lists_commands(): void
    {
        [$code, $out] = $this->cli();
        $this->assertSame(0, $code);
        $this->assertStringContainsString('make:page', $out);
        $this->assertStringContainsString('routes', $out);
        $this->assertStringContainsString('optimize', $out);
        $this->assertStringContainsString('skills:install', $out);
    }

    #[Test]
    public function unknown_command_fails(): void
    {
        [$code] = $this->cli('frobnicate');
        $this->assertSame(1, $code);
    }

    #[Test]
    public function skeleton_skill_files_exist(): void
    {
        $this->assertFileExists(Skeleton::skillDir() . '/SKILL.md');
        $this->assertFileExists(Skeleton::skillDir() . '/references/components.md');
        $this->assertFileExists(Skeleton::skillDir() . '/references/cli.md');
    }
}
