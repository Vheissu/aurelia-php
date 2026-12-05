<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Marks a class as a custom element. All fields optional; sensible defaults
 * come from the class name and a neighbouring `.html` file.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class CustomElement
{
    /**
     * @param string|null $template inline markup; takes precedence over templateFile
     * @param string|null $templateFile path to a `.html` file relative to the class file
     * @param list<string|array<string,mixed>> $bindables
     * @param list<string> $aliases
     * @param list<mixed> $dependencies
     * @param bool|callable(string): bool $capture capture non-bindable attributes for projection
     * @param array{mode: 'open'|'closed'}|null $shadowOptions
     * @param callable|class-string|string|null $processContent
     * @param string|null $viewEngine 'twig' for a Twig `template:`; inferred from `templateFile` extension otherwise
     */
    /**
     * Programmatic definition — the equivalent of aurelia-core's
     * `CustomElementDefinition.create` / `customElement({...})`.
     *
     * @param array<string, mixed> $def
     */
    public static function define(array $def): \Aurelia\TemplateCompiler\ElementComponentDefinition
    {
        return new \Aurelia\TemplateCompiler\ElementComponentDefinition(
            name: $def['name'] ?? '',
            type: $def['type'] ?? null,
            template: $def['template'] ?? null,
            bindables: self::normalizeBindables($def['bindables'] ?? []),
            aliases: $def['aliases'] ?? [],
            dependencies: $def['dependencies'] ?? [],
            containerless: $def['containerless'] ?? false,
            shadowOptions: $def['shadowOptions'] ?? null,
            capture: $def['capture'] ?? false,
            processContent: $def['processContent'] ?? null,
            needsCompile: $def['needsCompile'] ?? (($def['viewEngine'] ?? null) === null),
            viewEngine: $def['viewEngine'] ?? null,
        );
    }

    /**
     * @param list<string|array<string, mixed>>|array<string, mixed> $bindables
     * @return array<string, \Aurelia\TemplateCompiler\BindableDefinition>
     */
    private static function normalizeBindables(array $bindables): array
    {
        $out = [];
        foreach ($bindables as $key => $entry) {
            if (is_int($key) && is_string($entry)) {
                $out[$entry] = \Aurelia\TemplateCompiler\BindableDefinition::create($entry);
            } elseif (is_int($key) && is_array($entry) && isset($entry['name'])) {
                $out[$entry['name']] = \Aurelia\TemplateCompiler\BindableDefinition::create($entry['name'], $entry);
            } elseif (is_string($key)) {
                $out[$key] = \Aurelia\TemplateCompiler\BindableDefinition::create($key, $entry === true ? [] : (array) $entry);
            }
        }
        return $out;
    }

    /**
     * @param array<array-key, string|array<string, mixed>> $bindables
     * @param list<string> $aliases
     * @param list<mixed> $dependencies
     * @param array{mode?: string}|null $shadowOptions
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $template = null,
        public readonly ?string $templateFile = null,
        public readonly array $bindables = [],
        public readonly array $aliases = [],
        public readonly array $dependencies = [],
        public readonly mixed $capture = false,
        public readonly ?array $shadowOptions = null,
        public readonly bool $containerless = false,
        public readonly mixed $processContent = null,
        public readonly ?string $viewEngine = null,
    ) {
    }
}
