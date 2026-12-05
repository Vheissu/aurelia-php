<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * A custom element definition. `template` may be a markup string or (once
 * compiled) a prepared Dom\DocumentFragment; compiled definitions carry the
 * instruction rows + surrogates produced by TemplateCompiler.
 */
final class ElementComponentDefinition extends ComponentDefinition
{
    public const string TYPE = 'custom-element';

    /**
     * @param string|object $template markup string or prepared template element
     * @param callable(\Dom\Element, array<string, mixed>): bool|null $processContent
     * @param bool|callable(string): bool $capture
     * @param array{mode: 'open'|'closed'}|null $shadowOptions
     * @param list<list<Instruction\Instruction>> $instructions
     * @param list<Instruction\Instruction> $surrogates
     */
    public function __construct(
        string $name,
        ?string $type = null,
        public string|object|null $template = null,
        array $bindables = [],
        array $aliases = [],
        array $dependencies = [],
        public bool $containerless = false,
        public ?array $shadowOptions = null,
        /** @var bool|callable(string): bool */
        public mixed $capture = false,
        /** @var bool|null|callable(\Dom\Element, array<string, mixed>): bool */
        public mixed $processContent = null,
        public bool $needsCompile = true,
        public array $instructions = [],
        public array $surrogates = [],
        public bool $hasSlots = false,
        public bool $enhance = false,
        public ?string $templateFile = null,
        /** View engine name ('twig', …) for engine-rendered templates; null = the Aurelia template compiler. */
        public ?string $viewEngine = null,
    ) {
        parent::__construct($name, $type, $bindables, $aliases, $dependencies);
    }
}
