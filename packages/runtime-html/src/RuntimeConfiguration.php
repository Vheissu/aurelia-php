<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\Kernel\Container;
use Aurelia\TemplateCompiler\AttributeParser;
use Aurelia\TemplateCompiler\AttributePattern;
use Aurelia\TemplateCompiler\AttributePatternDefinition;
use Aurelia\TemplateCompiler\AttributePatternInterface;
use Aurelia\TemplateCompiler\BindingCommandInterface;
use Aurelia\TemplateCompiler\BindingCommandRegistry;
use Aurelia\TemplateCompiler\TemplateCompiler;
use Aurelia\TemplateCompiler\TemplateFactory;
use Aurelia\RuntimeHtml\Dom\AttrMapper;

/**
 * Holds the compiler pipeline for a container: attribute parser (built-in
 * + `#[AttributePattern]` extensions), binding-command registry
 * (built-in + `#[BindingCommand]` extensions), the template compiler
 * itself and the shared TemplateFactory/AttrMapper.
 */
final class RuntimeConfiguration
{
    private AttributeParser $attrParser;
    private BindingCommandRegistry $commandRegistry;
    private ?TemplateCompiler $compiler = null;
    private AttrMapper $attrMapper;
    private TemplateFactory $templateFactory;
    private ExpressionParser $exprParser;
    private bool $patternsRegistered = false;

    /** @var list<array{0: string, 1: class-string}> */

    /** @var list<class-string<AttributePatternInterface>> */
    private array $pendingPatterns = [];

    public function __construct(
        public readonly Container $container,
    ) {
        $this->attrParser = new AttributeParser();
        $this->attrParser->registerPattern(
            \Aurelia\TemplateCompiler\Pattern\BuiltInAttributePatterns::definitions(),
            new \Aurelia\TemplateCompiler\Pattern\BuiltInAttributePatterns(),
        );
        $this->commandRegistry = BindingCommandRegistry::withBuiltIns($this->attrParser);
        $this->attrMapper = new AttrMapper();
        $this->exprParser = new ExpressionParser();
        $this->templateFactory = new TemplateFactory($container->get(\Dom\HTMLDocument::class));
    }

    /**
     * @param class-string $class
     */
    public function registerExtension(string $type, string $name, string $class): void
    {
        if ($type === 'binding-command' && is_a($class, \Aurelia\TemplateCompiler\BindingCommandInterface::class, true)) {
            $this->commandRegistry->register($name, $class);
        } elseif ($type === 'attribute-pattern' && is_a($class, \Aurelia\TemplateCompiler\AttributePatternInterface::class, true)) {
            $this->pendingPatterns[] = $class;
            if ($this->patternsRegistered) {
                $this->addPatterns([$class]);
            }
        }
    }

    public function attrParser(): AttributeParser
    {
        if (!$this->patternsRegistered && $this->pendingPatterns !== []) {
            $this->addPatterns($this->pendingPatterns);
        }
        $this->patternsRegistered = true;
        return $this->attrParser;
    }

    /**
     * @param list<class-string<AttributePatternInterface>> $classes
     */
    private function addPatterns(array $classes): void
    {
        foreach ($classes as $class) {
            $defs = [];
            foreach ((new \ReflectionClass($class))->getAttributes(AttributePattern::class) as $attr) {
                /** @var AttributePattern $instance */
                $instance = $attr->newInstance();
                $defs[] = new AttributePatternDefinition($instance->pattern, $instance->symbols);
            }
            if ($defs !== []) {
                $this->attrParser->registerPattern($defs, $this->container->get($class));
            }
        }
    }

    public function commandRegistry(): BindingCommandRegistry
    {
        return $this->commandRegistry;
    }

    public function compiler(): TemplateCompiler
    {
        return $this->compiler ??= new TemplateCompiler(
            $this->exprParser,
            $this->attrParser(),
            $this->attrMapper,
            $this->container->get(ResourceResolver::class),
            $this->commandRegistry,
            $this->templateFactory,
        );
    }

    public function attrMapper(): AttrMapper
    {
        return $this->attrMapper;
    }

    public function templateFactory(): TemplateFactory
    {
        return $this->templateFactory;
    }

    public function exprParser(): ExpressionParser
    {
        return $this->exprParser;
    }
}
