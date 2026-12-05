<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\Kernel\Container;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Aurelia\TemplateCompiler\TemplateFactory;
use Aurelia\TemplateCompiler\BindableDefinition;
use Aurelia\TemplateCompiler\TemplateCompilerError;
use Aurelia\TemplateCompiler\TemplateCompilerException;
use function Aurelia\Kernel\kebabCase;

/**
 * Convention discovery and the production manifest.
 *
 * `discover($dir, $namespace)` scans a PSR-4 directory once and registers
 * every resource it finds globally: classes detected by suffix
 * convention or attributes, plus standalone `.html`/`.twig` files that
 * no class claims (those become template-only elements when their stem
 * carries a hyphen; `.twig` files starting with `_` are partials, not
 * elements).
 *
 * `useManifest($path)` registers the same set from a generated manifest
 * file with no directory scanning. `aurelia optimize` writes manifests;
 * `aurelia.php`/bootstrap files call `useManifest` when the file exists.
 *
 * Manifest format:
 * ```php
 * <?php
 * return [
 *     'classes' => ['App\\MyApp', 'App\\Pages\\HomePage'],
 *     'templateOnly' => ['hello-el' => '/abs/path/hello-el.html.twig'],
 *     'templatePaths' => ['/abs/path/src'],
 * ];
 * ```
 */
final class Discovery
{
    /** View-file basenames a class claims by convention. */
    private const array VIEW_SUFFIXES = ['.html', '.html.twig', '.twig'];

    /**
     * Scan $dir for *.php (PSR-4 under $namespace) and standalone view
     * files, registering everything found into $container.
     *
     * @return array{classes: list<string>, templateOnly: array<string, string>, templatePaths: list<string>} manifest data
     */
    public static function discover(Container $container, string $dir, string $namespace): array
    {
        $dir = rtrim($dir, '/');
        $namespace = trim($namespace, '\\') . '\\';

        /** @var list<string> $classes */
        $classes = [];
        /** @var array<string, string> $templateOnly name => path */
        $templateOnly = [];
        /** @var array<string, true> $claimedView stems claimed by class views */
        $claimedView = [];

        foreach (self::scan($dir, 'php') as $file) {
            $class = $namespace . str_replace('/', '\\', substr($file, strlen($dir) + 1, -4));
            if (!class_exists($class)) {
                continue;
            }
            $kind = Definitions::resourceKind($class);
            if ($kind === null) {
                continue;
            }
            Resources::registerClass($container, $class);
            $classes[] = $class;

            if ($kind['type'] === ElementComponentDefinition::TYPE) {
                // element classes claim <name>.* and <ShortName>.* views
                $short = (new \ReflectionClass($class))->getShortName();
                foreach (self::VIEW_SUFFIXES as $suffix) {
                    $claimedView[strtolower(dirname($file) . '/' . $kind['name'] . $suffix)] = true;
                    $claimedView[strtolower(dirname($file) . '/' . $short . $suffix)] = true;
                }
            }
        }

        foreach (self::scan($dir, 'html') as $file) {
            if (isset($claimedView[strtolower($file)])) {
                continue;
            }
            $name = kebabCase((string) pathinfo($file, PATHINFO_FILENAME));
            if (self::registerTemplateOnlyFile($container, $file, $name)) {
                $templateOnly[$name] = $file;
            }
        }

        foreach (self::scan($dir, 'twig') as $file) {
            if (isset($claimedView[strtolower($file)])) {
                continue;
            }
            $base = basename($file);
            $stem = str_ends_with($base, '.html.twig')
                ? substr($base, 0, -10)
                : substr($base, 0, -5);
            // only hyphen-stem files become elements; everything else is a
            // named template (layout.twig) or a partial (_nav.twig)
            if (!str_contains($stem, '-') || str_starts_with($stem, '_')) {
                continue;
            }
            $name = kebabCase($stem);
            if (self::registerTemplateOnlyFile($container, $file, $name)) {
                $templateOnly[$name] = $file;
            }
        }

        if ($container->has(TemplateRoots::class, true)) {
            $container->get(TemplateRoots::class)->add($dir);
        }

        return ['classes' => $classes, 'templateOnly' => $templateOnly, 'templatePaths' => [$dir]];
    }

    /**
     * Register the resources listed in a manifest file (written by
     * `aurelia optimize`). No directory scanning happens here.
     */
    public static function useManifest(Container $container, string $path): void
    {
        /** @var mixed $manifest */
        $manifest = require $path;
        if (!is_array($manifest) || !isset($manifest['classes'], $manifest['templateOnly'])) {
            throw RuntimeHtmlException::create(RuntimeHtmlError::InvalidManifest, $path);
        }
        foreach ((array) ($manifest['classes']) as $class) {
            if (is_string($class) && class_exists($class)) {
                Resources::registerClass($container, $class);
            }
        }
        foreach ((array) $manifest['templateOnly'] as $name => $file) {
            if (is_string($file) && is_file($file)) {
                self::registerTemplateOnlyFile($container, (string) $file, (string) $name);
            }
        }
        foreach ((array) ($manifest['templatePaths'] ?? []) as $dir) {
            if (is_string($dir) && $container->has(TemplateRoots::class, true)) {
                $container->get(TemplateRoots::class)->add($dir);
            }
        }
    }

    /**
     * Emit the PHP source for a manifest file.
     *
     * @param array{classes: list<string>, templateOnly: array<string, string>, templatePaths: list<string>} $manifest
     */
    public static function buildManifestFile(array $manifest): string
    {
        $classesList = '';
        foreach ($manifest['classes'] as $c) {
            $classesList .= '        ' . var_export($c, true) . ",\n";
        }
        $only = '';
        foreach ($manifest['templateOnly'] as $name => $file) {
            $only .= '        ' . var_export((string) $name, true) . ' => ' . var_export((string) $file, true) . ",\n";
        }
        $paths = '';
        foreach ($manifest['templatePaths'] as $dir) {
            $paths .= '        ' . var_export((string) $dir, true) . ",\n";
        }
        return <<<PHP
            <?php

            // Generated by `aurelia optimize` — do not edit.
            // Regenerate after adding or renaming resources.
            return [
                'classes' => [
            {$classesList}    ],
                'templateOnly' => [
            {$only}    ],
                'templatePaths' => [
            {$paths}    ],
            ];
            PHP . "\n";
    }

    /**
     * Register a standalone view file as a template-only element:
     * `.html` files get `<bindable>` declarations extracted exactly like
     * `<import>` does; `.twig` files carry their engine on the def.
     */
    public static function registerTemplateOnlyFile(Container $container, string $file, string $name): bool
    {
        $real = realpath($file);
        if ($real === false) {
            return false;
        }
        $markup = (string) file_get_contents($real);
        if (Definitions::engineForFile($real) !== null) {
            Resources::registerDefinition($container, new ElementComponentDefinition(
                name: $name,
                type: HtmlOnlyElement::class,
                template: $markup,
                templateFile: $real,
                needsCompile: false,
                viewEngine: Definitions::engineForFile($real),
            ));
            return true;
        }
        $bindables = [];
        if (stripos($markup, '<bindable') !== false) {
            $factory = new TemplateFactory(\Dom\HTMLDocument::createEmpty());
            $fragment = $factory->parseFragment($markup);
            $bindables = self::readBindableElements($fragment, $name);
            $markup = self::serializeFragment($fragment);
        }
        Resources::registerDefinition($container, new ElementComponentDefinition(
            name: $name,
            type: HtmlOnlyElement::class,
            template: $markup,
            bindables: $bindables,
            templateFile: $real,
        ));
        return true;
    }

    /**
     * Extract top-level `<bindable>` declarations; the elements are
     * removed from the markup. Mirrors TemplateCompiler::importFile.
     *
     * @return array<string, BindableDefinition>
     */
    private static function readBindableElements(\Dom\DocumentFragment $content, string $elName): array
    {
        $bindableEls = [];
        self::collectElements($content, 'BINDABLE', $bindableEls);
        $properties = [];
        $attributes = [];
        $bindables = [];
        foreach ($bindableEls as $bindableEl) {
            if ($bindableEl->parentNode !== $content) {
                throw TemplateCompilerException::create(TemplateCompilerError::LocalBindableNotUnderRoot, $elName);
            }
            $property = $bindableEl->getAttribute('name') ?? $bindableEl->getAttribute('property');
            if ($property === null) {
                throw TemplateCompilerException::create(TemplateCompilerError::LocalBindableNameMissing, $elName);
            }
            $attribute = $bindableEl->getAttribute('attribute');
            if (($attribute !== null && isset($attributes[$attribute])) || isset($properties[$property])) {
                throw TemplateCompilerException::create(TemplateCompilerError::LocalBindableDuplicate, $property, $attribute);
            }
            if ($attribute !== null) {
                $attributes[$attribute] = true;
            }
            $properties[$property] = true;
            $mode = $bindableEl->getAttribute('mode') ?? 'default';
            $bindableEl->parentNode->removeChild($bindableEl);
            $bindables[$property] = BindableDefinition::create($property, [
                'attribute' => $attribute ?? kebabCase($property),
                'mode' => $mode,
            ]);
        }
        return $bindables;
    }

    /** @param list<\Dom\Element> $out */
    private static function collectElements(\Dom\Node $node, string $nodeName, array &$out): void
    {
        foreach ($node->childNodes as $child) {
            if (!$child instanceof \Dom\Element) {
                continue;
            }
            if ($child->nodeName === $nodeName) {
                $out[] = $child;
            }
            self::collectElements($child, $nodeName, $out);
        }
    }

    private static function serializeFragment(\Dom\DocumentFragment $fragment): string
    {
        $doc = $fragment->ownerDocument;
        $markup = '';
        foreach ($fragment->childNodes as $node) {
            $markup .= $doc instanceof \Dom\HTMLDocument ? $doc->saveHtml($node) : '';
        }
        return $markup;
    }

    /** @return list<string> absolute file paths, sorted */
    private static function scan(string $dir, string $ext): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            if ($f->isFile() && $f->getExtension() === $ext) {
                $out[] = $f->getPathname();
            }
        }
        sort($out);
        return $out;
    }
}
