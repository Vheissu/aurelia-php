<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Parses attribute name/value pairs into AttrSyntax using registered
 * attribute patterns, then delegates to the pattern's handler.
 */
final class AttributeParser
{
    /** @internal */
    private readonly SyntaxInterpreter $interpreter;

    /** @var array<string, AttributePatternInterface|callable(string, string, string, list<string>): AttrSyntax> */
    private array $patternHandlers = [];

    /** @var list<AttributePatternDefinition> */
    private array $pendingDefs = [];

    private bool $initialized = false;

    public function __construct()
    {
        $this->interpreter = new SyntaxInterpreter();
    }

    /**
     * Register patterns handled by $handler: an AttributePatternInterface
     * instance or a callable (pattern, rawName, rawValue, parts) => AttrSyntax.
     *
     * @param list<AttributePatternDefinition> $patterns
     * @param AttributePatternInterface|callable(string, string, string, list<string>): AttrSyntax $handler
     */
    public function registerPattern(array $patterns, AttributePatternInterface|callable $handler): void
    {
        if ($this->initialized) {
            throw TemplateCompilerException::create(TemplateCompilerError::AttributePatternAlreadyInitialized);
        }
        foreach ($patterns as $def) {
            if (isset($this->patternHandlers[$def->pattern])) {
                throw TemplateCompilerException::create(TemplateCompilerError::AttributePatternDuplicate, $def->pattern);
            }
            $this->patternHandlers[$def->pattern] = $handler;
        }
        array_push($this->pendingDefs, ...$patterns);
    }

    public function parse(string $name, string $value): AttrSyntax
    {
        if (!$this->initialized) {
            $this->interpreter->add($this->pendingDefs);
            $this->initialized = true;
        }

        [$pattern, $parts] = $this->interpreter->interpret($name);
        if ($pattern === null) {
            return new AttrSyntax($name, $value, $name, null, null);
        }

        $handler = $this->patternHandlers[$pattern];
        if ($handler instanceof AttributePatternInterface) {
            return $handler->syntax($pattern, $name, $value, $parts);
        }
        return $handler($pattern, $name, $value, $parts);
    }
}
