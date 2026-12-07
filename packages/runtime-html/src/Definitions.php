<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\TemplateCompiler\AttributeComponentDefinition;
use Aurelia\TemplateCompiler\AttributePatternInterface;
use Aurelia\TemplateCompiler\BindableDefinition;
use Aurelia\TemplateCompiler\BindingCommandInterface;
use Aurelia\TemplateCompiler\ComponentDefinition;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use function Aurelia\Kernel\camelCase;
use function Aurelia\Kernel\kebabCase;

/**
 * Builds component definitions from PHP classes, honoring (in order):
 *  1. a static `$au` array definition on the class,
 *  2. PHP attributes (#[CustomElement], #[CustomAttribute], ...),
 *  3. naming conventions (kebab-cased short name minus suffix, `<name>.html`
 *     or `<ClassName>.html` next to the class file).
 */
final class Definitions
{
    /**
     * @var array<class-string, ElementComponentDefinition>
     */
    private static array $elementCache = [];

    /**
     * @var array<class-string, AttributeComponentDefinition>
     */
    private static array $attributeCache = [];

    /** @var array<string, array<string, mixed>> */
    private static array $resourceKindCache = [];

    /**
     * @param class-string $class
     */
    public static function elementDefinition(string $class): ElementComponentDefinition
    {
        return self::$elementCache[$class] ??= self::createElementDefinition($class);
    }

    /**
     * @param class-string $class
     */
    public static function attributeDefinition(string $class): AttributeComponentDefinition
    {
        return self::$attributeCache[$class] ??= self::createAttributeDefinition($class);
    }

    /**
     * The resource kind a class provides, if any: one of
     * `custom-element`, `custom-attribute`, `value-converter`,
     * `binding-behavior`, `binding-command`, `attribute-pattern`.
     *
     * @return array{type: string, name: string, aliases: list<string>}|null
     */
    public static function resourceKind(string $class): ?array
    {
        if (isset(self::$resourceKindCache[$class])) {
            /** @var array{type: string, name: string, aliases: list<string>}|null */
            $cached = self::$resourceKindCache[$class]['kind'] ?? null;
            return $cached;
        }
        $kind = self::detectResourceKind($class);
        self::$resourceKindCache[$class] = ['kind' => $kind];
        return $kind;
    }

    /**
     * @return array{type: string, name: string, aliases: list<string>}|null
     */
    private static function detectResourceKind(string $class): ?array
    {
        if (!class_exists($class)) {
            return null;
        }
        $rc = new \ReflectionClass($class);
        $short = $rc->getShortName();

        // static $au definition wins
        $au = self::staticAu($rc);
        if ($au !== null && isset($au['type'], $au['name'])) {
            return [
                'type' => $au['type'],
                'name' => $au['name'],
                'aliases' => array_values((array) ($au['aliases'] ?? [])),
            ];
        }

        $ceAttr = self::attr($rc, CustomElement::class);
        if ($ceAttr !== null) {
            return [
                'type' => ElementComponentDefinition::TYPE,
                'name' => $ceAttr->name ?? kebabCase(self::stripSuffix($short, 'CustomElement')),
                'aliases' => $ceAttr->aliases,
            ];
        }
        $tcAttr = self::attr($rc, TemplateController::class);
        if ($tcAttr !== null) {
            return [
                'type' => AttributeComponentDefinition::TYPE,
                'name' => $tcAttr->name ?? kebabCase(str_ends_with($short, 'TemplateController')
                    ? self::stripSuffix($short, 'TemplateController')
                    : self::stripSuffix($short, 'CustomAttribute')),
                'aliases' => $tcAttr->aliases,
            ];
        }
        $caAttr = self::attr($rc, CustomAttribute::class);
        if ($caAttr !== null) {
            return [
                'type' => AttributeComponentDefinition::TYPE,
                'name' => $caAttr->name ?? kebabCase(self::stripSuffix($short, 'CustomAttribute')),
                'aliases' => $caAttr->aliases,
            ];
        }
        if (self::attr($rc, ValueConverter::class) !== null) {
            $attr = self::attr($rc, ValueConverter::class);
            return [
                'type' => 'value-converter',
                'name' => $attr->name ?? camelCase(self::stripSuffix($short, 'ValueConverter')),
                'aliases' => [],
            ];
        }
        if (self::attr($rc, BindingBehavior::class) !== null) {
            $attr = self::attr($rc, BindingBehavior::class);
            return [
                'type' => 'binding-behavior',
                'name' => $attr->name ?? camelCase(self::stripSuffix($short, 'BindingBehavior')),
                'aliases' => [],
            ];
        }
        $cmdAttr = self::attr($rc, \Aurelia\TemplateCompiler\BindingCommand::class);
        if ($cmdAttr !== null || $rc->implementsInterface(BindingCommandInterface::class)) {
            return [
                'type' => 'binding-command',
                'name' => $cmdAttr->name ?? kebabCase(self::stripSuffix($short, 'BindingCommand')),
                'aliases' => $cmdAttr->aliases ?? [],
            ];
        }
        if ($rc->getAttributes(\Aurelia\TemplateCompiler\AttributePattern::class) !== []
            || $rc->implementsInterface(AttributePatternInterface::class)) {
            return [
                'type' => 'attribute-pattern',
                'name' => kebabCase($short),
                'aliases' => [],
            ];
        }
        if (self::attr($rc, LifecycleHooks::class) !== null) {
            return [
                'type' => 'lifecycle-hooks',
                'name' => kebabCase($short),
                'aliases' => [],
            ];
        }

        // conventions, no attribute required
        if (str_ends_with($short, 'TemplateController')) {
            return [
                'type' => AttributeComponentDefinition::TYPE,
                'name' => kebabCase(self::stripSuffix($short, 'TemplateController')),
                'aliases' => [],
            ];
        }
        if (str_ends_with($short, 'CustomAttribute')) {
            return [
                'type' => AttributeComponentDefinition::TYPE,
                'name' => kebabCase(self::stripSuffix($short, 'CustomAttribute')),
                'aliases' => [],
            ];
        }
        if (str_ends_with($short, 'ValueConverter')) {
            return [
                'type' => 'value-converter',
                'name' => camelCase(self::stripSuffix($short, 'ValueConverter')),
                'aliases' => [],
            ];
        }
        if (str_ends_with($short, 'BindingBehavior')) {
            return [
                'type' => 'binding-behavior',
                'name' => camelCase(self::stripSuffix($short, 'BindingBehavior')),
                'aliases' => [],
            ];
        }
        if (str_ends_with($short, 'CustomElement')) {
            return [
                'type' => ElementComponentDefinition::TYPE,
                'name' => kebabCase(self::stripSuffix($short, 'CustomElement')),
                'aliases' => [],
            ];
        }
        // a plain class is a component when its view sits next to it
        if (self::adjacentTemplate($rc, kebabCase($short), $short) !== null) {
            return [
                'type' => ElementComponentDefinition::TYPE,
                'name' => kebabCase($short),
                'aliases' => [],
            ];
        }
        return null;
    }

    /**
     * `<name>.html`/`<name>.twig`/`<name>.html.twig` or the `ShortName`
     * variants next to the class file.
     *
     * @param \ReflectionClass<object> $rc
     */
    public static function adjacentTemplate(\ReflectionClass $rc, string $name, string $short): ?string
    {
        return self::adjacentView($rc, $name, $short)?->file;
    }

    /**
     * The view file a class claims by convention, with its engine.
     * Both an `.html` and a `.twig` view for one class is a coded error.
     *
     * @param \ReflectionClass<object> $rc
     */
    public static function adjacentView(\ReflectionClass $rc, string $name, string $short): ?AdjacentView
    {
        $file = $rc->getFileName();
        if ($file === false) {
            return null;
        }
        $dir = dirname($file);
        /** @var array<string, string> engine (''=Aurelia) => file */
        $found = [];
        foreach ([
            $dir . '/' . $name . '.html' => '',
            $dir . '/' . $short . '.html' => '',
            $dir . '/' . $name . '.html.twig' => 'twig',
            $dir . '/' . $name . '.twig' => 'twig',
            $dir . '/' . $short . '.html.twig' => 'twig',
            $dir . '/' . $short . '.twig' => 'twig',
        ] as $candidate => $engine) {
            if (is_file($candidate)) {
                $found[$engine] ??= $candidate;
            }
        }
        if ($found === []) {
            return null;
        }
        if (isset($found['']) && isset($found['twig'])) {
            throw RuntimeHtmlException::create(
                RuntimeHtmlError::AmbiguousViewFiles,
                $rc->getName(),
                $found[''],
                $found['twig'],
            );
        }
        $engine = array_key_first($found);
        return new AdjacentView($found[$engine], $engine === '' ? null : $engine);
    }

    /**
     * The view engine for a template-file path, from its extension
     * (`.twig` covers `.html.twig`).
     */
    public static function engineForFile(?string $file): ?string
    {
        return $file !== null && str_ends_with($file, '.twig') ? 'twig' : null;
    }

    /**
     * @param \ReflectionClass<object> $rc
     * @return array<string, mixed>|null
     */
    private static function staticAu(\ReflectionClass $rc): ?array
    {
        if ($rc->hasProperty('au') && $rc->getProperty('au')->isStatic()) {
            /** @var array<string, mixed>|null */
            $au = $rc->getStaticPropertyValue('au');
            return is_array($au) ? $au : null;
        }
        return null;
    }

    /**
     * @template T of object
     * @param \ReflectionClass<object> $rc
     * @param class-string<T> $attrClass
     * @return T|null
     */
    private static function attr(\ReflectionClass $rc, string $attrClass): ?object
    {
        $attrs = $rc->getAttributes($attrClass);
        return $attrs === [] ? null : $attrs[0]->newInstance();
    }

    /**
     * @template T of object
     * @param class-string<T> $attrClass
     * @param \ReflectionProperty|\ReflectionParameter $target
     * @return list<T>
     */
    private static function attrsOn(string $attrClass, \ReflectionProperty|\ReflectionParameter $target): array
    {
        $out = [];
        foreach ($target->getAttributes($attrClass) as $attr) {
            $out[] = $attr->newInstance();
        }
        return $out;
    }

    private static function stripSuffix(string $name, string $suffix): string
    {
        return str_ends_with($name, $suffix) ? substr($name, 0, -strlen($suffix)) : $name;
    }

    /**
     * @param class-string $class
     */
    private static function createElementDefinition(string $class): ElementComponentDefinition
    {
        $rc = new \ReflectionClass($class);
        $au = self::staticAu($rc);
        $attr = self::attr($rc, CustomElement::class);
        $short = $rc->getShortName();

        $name = $au['name'] ?? $attr->name ?? kebabCase(self::stripSuffix($short, 'CustomElement'));

        $viewEngine = $au['viewEngine'] ?? $attr->viewEngine ?? null;

        $template = $au['template'] ?? $attr->template ?? null;
        $templateFile = $au['templateFile'] ?? $attr->templateFile ?? null;
        if ($template === null && $templateFile === null) {
            // convention: <kebab-name>.<ext> then <ClassName>.<ext> next to the class file
            $view = self::adjacentView($rc, $name, $short);
            $templateFile = $view?->file;
            $viewEngine ??= $view?->engine;
        }
        if ($template === null && $templateFile !== null) {
            $resolved = str_starts_with($templateFile, '/')
                ? $templateFile
                : dirname((string) $rc->getFileName()) . '/' . $templateFile;
            $real = realpath($resolved);
            if ($real !== false && is_file($real)) {
                $templateFile = $real;
                $template = (string) file_get_contents($real);
            } else {
                $templateFile = null;
            }
        } elseif ($templateFile !== null && !str_starts_with($templateFile, '/')) {
            $real = realpath(dirname((string) $rc->getFileName()) . '/' . $templateFile);
            $templateFile = $real !== false ? $real : $templateFile;
        }
        $viewEngine ??= self::engineForFile($templateFile);

        /** @var list<string> $aliases */
        $aliases = [...(array) ($au['aliases'] ?? []), ...(array) ($attr->aliases ?? [])];
        /** @var list<mixed> $dependencies */
        $dependencies = [...(array) ($au['dependencies'] ?? []), ...(array) ($attr->dependencies ?? [])];
        return new ElementComponentDefinition(
            name: $name,
            type: $class,
            template: $template,
            bindables: self::bindables($rc, [...(array) ($au['bindables'] ?? []), ...(array) ($attr->bindables ?? [])]),
            aliases: $aliases,
            dependencies: $dependencies,
            containerless: ($au['containerless'] ?? null) ?? ($attr->containerless ?? false),
            shadowOptions: ($au['shadowOptions'] ?? null) ?? $attr?->shadowOptions,
            capture: ($au['capture'] ?? null) ?? ($attr->capture ?? false),
            processContent: self::resolveProcessContent(($au['processContent'] ?? null) ?? $attr?->processContent, $class),
            needsCompile: $viewEngine === null,
            templateFile: $templateFile,
            viewEngine: $viewEngine,
        );
    }

    /**
     * @param class-string $class
     */
    private static function createAttributeDefinition(string $class): AttributeComponentDefinition
    {
        $rc = new \ReflectionClass($class);
        $au = self::staticAu($rc);
        $attr = self::attr($rc, CustomAttribute::class);
        $tcAttr = self::attr($rc, TemplateController::class);
        $short = $rc->getShortName();
        $isTc = ($au['isTemplateController'] ?? null) ?? ($tcAttr !== null || str_ends_with($short, 'TemplateController'));

        $name = $au['name'] ?? $tcAttr->name ?? $attr->name
            ?? kebabCase(str_ends_with($short, 'TemplateController')
                ? self::stripSuffix($short, 'TemplateController')
                : self::stripSuffix($short, 'CustomAttribute'));

        return new AttributeComponentDefinition(
            name: $name,
            type: $class,
            bindables: self::bindables($rc, [
                ...(array) ($au['bindables'] ?? []),
                ...(array) ($attr->bindables ?? []),
                ...(array) ($tcAttr->bindables ?? []),
            ]),
            aliases: array_values([...(array) ($au['aliases'] ?? []), ...(array) ($attr->aliases ?? []), ...(array) ($tcAttr->aliases ?? [])]),
            dependencies: array_values([...(array) ($au['dependencies'] ?? []), ...(array) ($attr->dependencies ?? []), ...(array) ($tcAttr->dependencies ?? [])]),
            isTemplateController: (bool) $isTc,
            noMultiBindings: ($au['noMultiBindings'] ?? null) ?? ($attr->noMultiBindings ?? false),
            defaultProperty: ($au['defaultProperty'] ?? null) ?? ($tcAttr->defaultProperty ?? null) ?? ($attr->defaultProperty ?? 'value'),
            linkTarget: ($au['linkTarget'] ?? null) ?? $tcAttr?->linkTarget,
        );
    }

    /**
     * Bindable declarations from: `#[Bindable]` properties / promoted ctor
     * params, a static `$bindables` list, and definition-level entries.
     *
     * @param \ReflectionClass<object> $rc
     * @param array<array-key, mixed> $declared
     * @return array<string, BindableDefinition>
     */
    private static function bindables(\ReflectionClass $rc, array $declared): array
    {
        $out = [];

        // static $bindables = ['prop', 'other' => ['mode' => ...]]
        if ($rc->hasProperty('bindables') && $rc->getProperty('bindables')->isStatic()) {
            /** @var array<array-key, mixed> $static */
            $static = $rc->getStaticPropertyValue('bindables') ?? [];
            $declared = [...$declared, ...$static];
        }

        foreach ($declared as $key => $entry) {
            if (is_int($key) && is_string($entry)) {
                $out[$entry] = BindableDefinition::create($entry);
            } elseif (is_int($key) && is_array($entry) && isset($entry['name'])) {
                $out[$entry['name']] = BindableDefinition::create($entry['name'], $entry);
            } elseif (is_string($key)) {
                $out[$key] = BindableDefinition::create($key, $entry === true ? [] : (array) $entry);
            }
        }

        // #[Bindable] properties
        foreach ($rc->getProperties() as $prop) {
            foreach (self::attrsOn(Bindable::class, $prop) as $bindable) {
                $name = $bindable->name ?? $prop->getName();
                $out[$name] = BindableDefinition::create($name, [
                    'mode' => $bindable->mode,
                    'attribute' => $bindable->attribute,
                    'set' => self::resolveSet($bindable->set, $rc->getName(), $prop->getName()),
                    'primary' => $bindable->primary,
                ]);
            }
        }

        // #[Bindable] promoted constructor params
        $ctor = $rc->getConstructor();
        if ($ctor !== null) {
            foreach ($ctor->getParameters() as $param) {
                if (!$param->isPromoted()) {
                    continue;
                }
                foreach (self::attrsOn(Bindable::class, $param) as $bindable) {
                    $name = $bindable->name ?? $param->getName();
                    $out[$name] = BindableDefinition::create($name, [
                        'mode' => $bindable->mode,
                        'attribute' => $bindable->attribute,
                        'set' => self::resolveSet($bindable->set, $rc->getName(), $param->getName()),
                        'primary' => $bindable->primary,
                    ]);
                }
            }
        }

        return $out;
    }

    /**
     * Resolve a `set` coercion: Closure stays; string is a static or
     * instance method name on the declaring class.
     */
    private static function resolveSet(mixed $set, string $class, string $prop): ?callable
    {
        if ($set === null) {
            return null;
        }
        if ($set instanceof \Closure || is_callable($set)) {
            return $set instanceof \Closure ? $set : \Closure::fromCallable($set);
        }
        if (is_string($set) && method_exists($class, $set)) {
            $method = new \ReflectionMethod($class, $set);
            if ($method->isStatic()) {
                /** @var callable(): mixed */
                $callable = [$class, $set];
                return $callable;
            }
        }
        return null;
    }

    private static function resolveProcessContent(mixed $processContent, string $class): ?callable
    {
        if ($processContent === null) {
            return null;
        }
        if ($processContent instanceof \Closure) {
            return $processContent;
        }
        if (is_string($processContent) && method_exists($class, $processContent)) {
            /** @var callable(): mixed */
            $callable = [$class, $processContent];
            return $callable;
        }
        if (is_callable($processContent)) {
            return $processContent instanceof \Closure ? $processContent : \Closure::fromCallable($processContent);
        }
        return null;
    }
}
