<?php

declare(strict_types=1);

namespace Aurelia\Cli;

/**
 * Writes convention-style resource files: no attributes unless the
 * resource needs one — suffixes carry the resource kind.
 */
final class Generator
{
    public function __construct(private readonly Project $project)
    {
    }

    public static function studly(string $name): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $name)));
    }

    public static function kebab(string $name): string
    {
        $name = (string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name);
        return strtolower(str_replace('_', '-', $name));
    }

    /**
     * @return array{files: list<string>, hint: string|null}
     */
    public function component(string $name, ?string $route, bool $html = false): array
    {
        $class = self::studly($name);
        $dir = $this->srcDir('Components');
        $files = [
            $this->writeClass($dir, $class, 'Components', $this->componentBody($class, $route)),
            $this->writeFile($dir . '/' . self::kebab($class) . $this->viewExt($html), "<p>{$this->tag($class)} works</p>\n"),
        ];
        return ['files' => $files, 'hint' => $this->routeHint($class, 'Components', $route)];
    }

    /**
     * @return array{files: list<string>, hint: string|null}
     */
    public function page(string $name, ?string $route, bool $html = false): array
    {
        $class = self::studly($name);
        $dir = $this->srcDir('Pages');
        $files = [
            $this->writeClass($dir, $class, 'Pages', $this->componentBody($class, $route ?? '')),
            $this->writeFile($dir . '/' . self::kebab($class) . $this->viewExt($html), "<h1>{$class}</h1>\n"),
        ];
        return ['files' => $files, 'hint' => $this->routeHint($class, 'Pages', $route)];
    }

    /** Twig is the default view language; --html picks the Aurelia syntax. */
    private function viewExt(bool $html): string
    {
        return $html ? '.html' : '.html.twig';
    }

    /** @return array{files: list<string>, hint: string|null} */
    public function attribute(string $name): array
    {
        $class = $this->suffixed($name, 'CustomAttribute');
        return ['files' => [$this->writeClass($this->srcDir('Attributes'), $class, 'Attributes', <<<PHP
            use Aurelia\\RuntimeHtml\\Bindable;

            final class {$class}
            {
                #[Bindable]
                public mixed \$value = null;
            }
            PHP)], 'hint' => null];
    }

    /** @return array{files: list<string>, hint: string|null} */
    public function templateController(string $name): array
    {
        $class = $this->suffixed($name, 'TemplateController');
        return ['files' => [$this->writeClass($this->srcDir('Attributes'), $class, 'Attributes', <<<PHP
            use Aurelia\\RuntimeHtml\\Bindable;

            final class {$class}
            {
                #[Bindable]
                public mixed \$value = null;
            }
            PHP)], 'hint' => null];
    }

    /** @return array{files: list<string>, hint: string|null} */
    public function valueConverter(string $name): array
    {
        $class = $this->suffixed($name, 'ValueConverter');
        return ['files' => [$this->writeClass($this->srcDir('ValueConverters'), $class, 'ValueConverters', <<<PHP
            final class {$class}
            {
                public function toView(mixed \$value): mixed
                {
                    return \$value;
                }
            }
            PHP)], 'hint' => null];
    }

    /** @return array{files: list<string>, hint: string|null} */
    public function bindingBehavior(string $name): array
    {
        $class = $this->suffixed($name, 'BindingBehavior');
        return ['files' => [$this->writeClass($this->srcDir('BindingBehaviors'), $class, 'BindingBehaviors', <<<PHP
            use Aurelia\\Runtime\\Scope;
            use Aurelia\\RuntimeHtml\\Binding\\Binding;

            final class {$class}
            {
                public function bind(Scope \$scope, Binding \$binding, mixed ...\$args): void
                {
                }

                public function unbind(Scope \$scope, Binding \$binding): void
                {
                }
            }
            PHP)], 'hint' => null];
    }

    private function componentBody(string $class, ?string $route): string
    {
        $routeAttr = '';
        if ($route !== null) {
            $routeAttr = "use Aurelia\\Router\\Route;\nuse Aurelia\\RuntimeHtml\\Bindable;\n\n"
                . "#[Route(path: '{$route}')]\n";
        } else {
            $routeAttr = "use Aurelia\\RuntimeHtml\\Bindable;\n\n";
        }
        return $routeAttr . <<<PHP
            final class {$class}
            {
                #[Bindable]
                public string \$title = '';
            }
            PHP;
    }

    private function routeHint(string $class, string $subNs, ?string $route): ?string
    {
        if ($route === null) {
            return null;
        }
        $ns = ($this->project->srcNamespace() ?? ['App\\'])[0] . $subNs . '\\' . $class;
        return "Register it on the parent route's `routes` array, e.g. ['path' => '{$route}', 'component' => {$ns}::class].";
    }

    private function tag(string $class): string
    {
        return self::kebab($class);
    }

    private function suffixed(string $name, string $suffix): string
    {
        $class = self::studly($name);
        return str_ends_with($class, $suffix) ? $class : $class . $suffix;
    }

    private function srcDir(string $sub): string
    {
        $src = $this->project->srcNamespace();
        if ($src === null) {
            throw new \RuntimeException('No autoload.psr-4 mapping found in composer.json — cannot locate the source directory.');
        }
        return $src[1] . '/' . $sub;
    }

    private function writeClass(string $dir, string $class, string $subNs, string $body): string
    {
        $ns = ($this->project->srcNamespace() ?? ['App\\'])[0] . $subNs;
        return $this->writeFile($dir . '/' . $class . '.php', <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$ns};

            {$body}

            PHP);
    }

    private function writeFile(string $path, string $contents): string
    {
        if (file_exists($path)) {
            throw new \RuntimeException("{$path} already exists.");
        }
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true)) {
            throw new \RuntimeException('Cannot create directory ' . dirname($path));
        }
        file_put_contents($path, $contents);
        return $path;
    }
}
