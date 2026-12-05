<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\Ast\Interpolation;
use Aurelia\ExpressionParser\Ast\PrimitiveLiteralExpression;
use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\Kernel\Container;
use Aurelia\TemplateCompiler\Instruction\HydrateAttributeInstruction;
use Aurelia\TemplateCompiler\Instruction\HydrateElementInstruction;
use Aurelia\TemplateCompiler\Instruction\HydrateLetElementInstruction;
use Aurelia\TemplateCompiler\Instruction\HydrateTemplateControllerInstruction;
use Aurelia\TemplateCompiler\Instruction\Instruction;
use Aurelia\TemplateCompiler\Instruction\InterpolationInstruction;
use Aurelia\TemplateCompiler\Instruction\IteratorBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\LetBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\PropertyBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\SetAttributeInstruction;
use Aurelia\TemplateCompiler\Instruction\SetClassAttributeInstruction;
use Aurelia\TemplateCompiler\Instruction\SetPropertyInstruction;
use Aurelia\TemplateCompiler\Instruction\SetStyleAttributeInstruction;
use Aurelia\TemplateCompiler\Instruction\SpreadElementPropBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\SpreadTransferedBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\SpreadValueBindingInstruction;
use Aurelia\TemplateCompiler\Instruction\TextBindingInstruction;
use function Aurelia\Kernel\camelCase;
use function Aurelia\Kernel\kebabCase;
use function Aurelia\Kernel\pascalCase;

/**
 * Port of aurelia-core template-compiler.ts: turns markup into a compiled
 * definition (marked fragment + per-target instruction rows + surrogates).
 *
 * PHP differences from the TS implementation:
 * - `<template>` contents are re-parsed from innerHTML (PHP's Dom API does
 *   not expose `->content`); see TemplateFactory.
 * - `<import from>` is a spec extension: `./*.html` files are resolved
 *   relative to the importing template file, class-strings resolved
 *   through the container.
 */
final class TemplateCompiler
{
    public const string LOCAL_TEMPLATE_IDENTIFIER = 'as-custom-element';

    public bool $debug = false;
    public bool $resolveResources = true;

    public function __construct(
        private readonly ExpressionParser $exprParser,
        private readonly AttributeParser $attrParser,
        private readonly AttrMapperInterface $attrMapper,
        private readonly ResourceResolverInterface $resourceResolver,
        private readonly BindingCommandRegistry $commandRegistry,
        private readonly TemplateFactory $templateFactory,
    ) {
    }

    public function compile(ElementComponentDefinition $definition, Container $container): ElementComponentDefinition
    {
        if ($definition->template === null || $definition->needsCompile === false) {
            return $definition;
        }

        $context = new CompilationContext(
            definition: $definition,
            container: $container,
            parent: null,
            root: null,
            exprParser: $this->exprParser,
            attrParser: $this->attrParser,
            attrMapper: $this->attrMapper,
            resourceResolver: $this->resourceResolver,
            commandRegistry: $this->commandRegistry,
            factory: $this->templateFactory,
        );

        if (is_string($definition->template)) {
            $fragment = $this->templateFactory->parseFragment($definition->template);
        } elseif ($definition->template instanceof \Dom\Element) {
            $fragment = $this->templateFactory->templateContent($definition->template);
        } elseif ($definition->template instanceof \Dom\DocumentFragment) {
            $fragment = $definition->template;
        } else {
            throw TemplateCompilerException::create(TemplateCompilerError::InvalidTemplate, 'template must be a string, Element or DocumentFragment');
        }

        // A lone root <template> carries surrogate attributes on itself.
        $surrogateEl = null;
        if ($fragment->childElementCount === 1 && $fragment->childNodes->length === 1) {
            $only = $fragment->firstElementChild;
            if ($only !== null && $only->nodeName === 'TEMPLATE') {
                $surrogateEl = $only;
                $fragment = $this->templateFactory->templateContent($only);
            }
        }

        $this->compileImports($fragment, $context, $definition);

        if ($surrogateEl !== null && $surrogateEl->hasAttribute(self::LOCAL_TEMPLATE_IDENTIFIER)) {
            throw TemplateCompilerException::create(TemplateCompilerError::RootIsLocal, $definition->name);
        }

        $this->compileLocalElement($fragment, $context);
        $this->compileNode($fragment, $context);

        $compiled = new ElementComponentDefinition(
            name: $definition->name === '' ? self::generateName() : $definition->name,
            type: $definition->type,
            template: $fragment,
            bindables: $definition->bindables,
            aliases: $definition->aliases,
            dependencies: [...$definition->dependencies, ...$context->deps],
            containerless: $definition->containerless,
            shadowOptions: $definition->shadowOptions,
            capture: $definition->capture,
            processContent: $definition->processContent,
            needsCompile: false,
            instructions: $context->rows,
            surrogates: $surrogateEl !== null ? $this->compileSurrogate($surrogateEl, $context) : [],
            hasSlots: $context->hasSlot,
            enhance: $definition->enhance,
            templateFile: $definition->templateFile,
        );

        return $compiled;
    }

    private static int $anonymousId = 0;

    public static function generateName(): string
    {
        return 'anonymous-' . ++self::$anonymousId;
    }

    /**
     * Compile attributes used from a spread (`...$attrs` / `compileSpread`).
     *
     * @param list<AttrSyntax> $attrSyntaxs
     * @return list<Instruction>
     */
    public function compileSpread(
        ElementComponentDefinition $requestor,
        array $attrSyntaxs,
        Container $container,
        \Dom\Element $target,
        ?ElementComponentDefinition $targetDef = null,
    ): array {
        $context = new CompilationContext(
            definition: $requestor,
            container: $container,
            parent: null,
            root: null,
            exprParser: $this->exprParser,
            attrParser: $this->attrParser,
            attrMapper: $this->attrMapper,
            resourceResolver: $this->resourceResolver,
            commandRegistry: $this->commandRegistry,
            factory: $this->templateFactory,
        );
        $instructions = [];
        $elDef = $targetDef ?? $context->findElement(strtolower($target->nodeName));
        $isCustomElement = $elDef !== null;
        $attrInstructions = null;

        foreach ($attrSyntaxs as $attrSyntax) {
            $attrTarget = $attrSyntax->target;
            $attrValue = $attrSyntax->rawValue;

            if ($attrTarget === '...$attrs') {
                $instructions[] = new SpreadTransferedBindingInstruction();
                continue;
            }

            $bindingCommand = $context->getCommand($attrSyntax);
            if ($bindingCommand !== null && $bindingCommand->ignoreAttr) {
                $instructions[] = $bindingCommand->build(
                    new CommandBuildInfo($target, $attrSyntax, null, null),
                    $this->exprParser,
                    $this->attrMapper,
                );
                continue;
            }

            if ($isCustomElement) {
                $bindablesInfo = $context->getBindables($elDef);
                $bindable = $bindablesInfo->attrs[$attrTarget] ?? null;
                if ($bindable !== null) {
                    if ($bindingCommand === null) {
                        $expr = $this->exprParser->parse($attrValue, ExpressionType::Interpolation);
                        $instructions[] = new SpreadElementPropBindingInstruction(
                            $expr === null
                                ? new SetPropertyInstruction($attrValue, $bindable->name)
                                : new InterpolationInstruction($expr, $bindable->name)
                        );
                    } else {
                        $instructions[] = new SpreadElementPropBindingInstruction(
                            $bindingCommand->build(
                                new CommandBuildInfo($target, $attrSyntax, $bindable, $elDef),
                                $this->exprParser,
                                $this->attrMapper,
                            )
                        );
                    }
                    continue;
                }
            }

            $attrDef = $context->findAttr($attrTarget);
            if ($attrDef !== null) {
                if ($attrDef->isTemplateController) {
                    throw TemplateCompilerException::create(TemplateCompilerError::NoSpreadTemplateController, $attrTarget);
                }
                $attrBindableInstructions = $this->compileCustomAttributeBindables(
                    $target, $attrDef, $attrSyntax, $attrValue, $bindingCommand, $context,
                    treatEmptyAsNoBinding: false,
                );
                $attrInstructions ??= [];
                $attrInstructions[] = new HydrateAttributeInstruction(
                    res: $this->resolveResources ? $attrDef : $attrDef->name,
                    alias: $attrDef->aliases !== [] && in_array($attrTarget, $attrDef->aliases, true) ? $attrTarget : null,
                    props: $attrBindableInstructions,
                );
                continue;
            }

            if ($bindingCommand === null) {
                $expr = $this->exprParser->parse($attrValue, ExpressionType::Interpolation);
                if ($expr !== null) {
                    $instructions[] = new InterpolationInstruction(
                        from: $expr,
                        to: $this->attrMapper->map($target, $attrTarget) ?? camelCase($attrTarget),
                    );
                } else {
                    match ($attrTarget) {
                        'class' => $instructions[] = new SetClassAttributeInstruction($attrValue),
                        'style' => $instructions[] = new SetStyleAttributeInstruction($attrValue),
                        default => $instructions[] = new SetAttributeInstruction($attrValue, $attrTarget),
                    };
                }
            } else {
                $instructions[] = $bindingCommand->build(
                    new CommandBuildInfo($target, $attrSyntax, null, null),
                    $this->exprParser,
                    $this->attrMapper,
                );
            }
        }

        if ($attrInstructions !== null) {
            return [...$attrInstructions, ...$instructions];
        }
        return $instructions;
    }

    /**
     * Compile attributes on the root `<template>` surrogate element.
     * @return list<Instruction>
     */
    private function compileSurrogate(\Dom\Element $el, CompilationContext $context): array
    {
        static $invalid = ['id' => true, 'name' => true, 'au-slot' => true, 'as-element' => true];

        $attrs = $el->attributes;
        for ($i = 0, $ii = $attrs->length; $i < $ii; ++$i) {
            /** @var \Dom\Attr $attr */
            $attr = $attrs->item($i);
            $attrSyntax = $context->attrParser->parse($attr->name, $attr->value);
            if (isset($invalid[$attrSyntax->target])) {
                throw TemplateCompilerException::create(TemplateCompilerError::InvalidSurrogateAttribute, $attr->name);
            }
        }

        $surrogateCaptures = [];
        ['tc' => $tcInstructions, 'attrs' => $attrInstructions, 'plain' => $plainAttrInstructions] =
            $this->classifyAttributes($el, null, $surrogateCaptures, $context, generateStaticAttrInstructions: true);

        if ($tcInstructions !== null && $tcInstructions !== []) {
            $tcDef = $tcInstructions[0]->res;
            $tcName = is_string($tcDef) ? $tcDef : $tcDef->name;
            throw TemplateCompilerException::create(TemplateCompilerError::NoTemplateControllerOnSurrogate, $tcName);
        }

        return $attrInstructions !== null
            ? [...$attrInstructions, ...($plainAttrInstructions ?? [])]
            : ($plainAttrInstructions ?? []);
    }

    private function compileNode(\Dom\Node $node, CompilationContext $context): ?\Dom\Node
    {
        switch ($node->nodeType) {
            case 1:
                /** @var \Dom\Element $node */
                if ($node->nodeName === 'LET') {
                    return $this->compileLet($node, $context);
                }
                return $this->compileElement($node, $context);
            case 3:
                /** @var \Dom\Text $node */
                return $this->compileText($node, $context);
            case 11:
                $current = $node->firstChild;
                while ($current !== null) {
                    $current = $this->compileNode($current, $context);
                }
                break;
        }
        return $node->nextSibling;
    }

    private function compileLet(\Dom\Element $el, CompilationContext $context): ?\Dom\Node
    {
        $attrs = $el->attributes;
        $letInstructions = [];
        $toBindingContext = false;

        for ($i = 0, $ii = $attrs->length; $i < $ii; ++$i) {
            /** @var \Dom\Attr $attr */
            $attr = $attrs->item($i);
            $attrName = $attr->name;
            $attrValue = $attr->value;
            if ($attrName === 'to-binding-context') {
                $toBindingContext = true;
                continue;
            }

            $attrSyntax = $context->attrParser->parse($attrName, $attrValue);
            $realAttrTarget = $attrSyntax->target;
            $realAttrValue = $attrSyntax->rawValue;

            $bindingCommand = $context->getCommand($attrSyntax);
            if ($bindingCommand !== null) {
                if ($attrSyntax->command === 'bind') {
                    $letInstructions[] = new LetBindingInstruction(
                        from: $this->exprParser->parse($realAttrValue, ExpressionType::IsProperty),
                        to: $this->normalizeLetBindingTarget($realAttrTarget),
                    );
                } else {
                    throw TemplateCompilerException::create(TemplateCompilerError::InvalidLetCommand, $attrName);
                }
                continue;
            }

            $expr = $this->exprParser->parse($realAttrValue, ExpressionType::Interpolation);
            $letInstructions[] = new LetBindingInstruction(
                from: $expr ?? new PrimitiveLiteralExpression($realAttrValue),
                to: $this->normalizeLetBindingTarget($realAttrTarget),
            );
        }
        $context->rows[] = [new HydrateLetElementInstruction($letInstructions, $toBindingContext)];
        $this->markAsTarget($el, $context);
        return $el->nextSibling;
    }

    private function normalizeLetBindingTarget(string $target): string
    {
        return str_contains($target, '_')
            ? (string) preg_replace_callback('/-+([A-Za-z0-9])/', static fn ($m) => strtoupper($m[1]), $target)
            : camelCase($target);
    }

    private function compileElement(\Dom\Element $el, CompilationContext $context): ?\Dom\Node
    {
        $nextSibling = $el->nextSibling;
        $elName = strtolower($el->getAttribute('as-element') ?? $el->nodeName);
        $elDef = $context->findElement($elName);

        $isCustomElement = $elDef !== null;
        $isShadowDom = $isCustomElement && $elDef->shadowOptions !== null;
        $captures = $elDef !== null && $elDef->capture !== false ? [] : [];

        if ($elName === 'slot') {
            if ($context->root->def->shadowOptions === null) {
                throw TemplateCompilerException::create(TemplateCompilerError::SlotWithoutShadowDom, $context->root->def->name);
            }
            $context->root->hasSlot = true;
        }

        $processContentResult = true;
        $elementMetadata = [];
        if ($isCustomElement && is_callable($elDef->processContent)) {
            $processContentResult = ($elDef->processContent)($el, $elementMetadata);
        }

        ['tc' => $tcInstructions, 'attrs' => $attrInstructions, 'bindables' => $elBindableInstructions, 'plain' => $plainAttrInstructions, 'containerless' => $hasContainerless]
            = $this->classifyAttributes($el, $elDef, $captures, $context);

        if ($this->shouldReorderAttrs($el, $plainAttrInstructions) && $plainAttrInstructions !== null && count($plainAttrInstructions) > 1) {
            $this->reorderAttrs($el, $plainAttrInstructions);
        }

        $elementInstruction = null;
        if ($isCustomElement) {
            $elementInstruction = new HydrateElementInstruction(
                res: $this->resolveResources ? $elDef : $elDef->name,
                props: $elBindableInstructions ?? [],
                projections: null,
                containerless: $hasContainerless,
                captures: $captures,
                data: $elementMetadata,
            );
        }

        $instructions = null;
        $needsMarker = false;
        if ($plainAttrInstructions !== null || $elementInstruction !== null || $attrInstructions !== null) {
            $instructions = [
                ...($elementInstruction !== null ? [$elementInstruction] : []),
                ...($attrInstructions ?? []),
                ...($plainAttrInstructions ?? []),
            ];
            $needsMarker = true;
        }

        if (!$isCustomElement && ($el->nodeName === 'TEXTAREA' || $el->nodeName === 'TITLE')) {
            $expr = $this->exprParser->parse((string) $el->textContent, ExpressionType::Interpolation);
            if ($expr !== null) {
                $instructions ??= [];
                $instructions[] = new InterpolationInstruction($expr, 'textContent', isTextContent: true);
                $needsMarker = true;
                $el->textContent = '';
            }
        }

        if ($tcInstructions !== null && $tcInstructions !== []) {
            $tcCount = count($tcInstructions);
            $tcIndex = $tcCount - 1;
            $tcInstruction = $tcInstructions[$tcIndex];
            $nextTcDefinition = $this->getAttributeDefinition($tcInstruction, $context);

            $this->replaceByMarker($el, $context);
            if ($el->nodeName === 'TEMPLATE') {
                $tcContent = $this->templateFactory->templateContent($el);
            } else {
                $tcContent = $context->factory->document()->createDocumentFragment();
                $tcContent->appendChild($el);
            }

            $tcChildContext = $context->createChild($instructions === null ? [] : [$instructions]);

            if ($processContentResult !== false) {
                $projections = $this->extractProjections($el, $isCustomElement, $isShadowDom, $elName, $context);
                if ($projections !== null && $elementInstruction !== null) {
                    $elementInstruction->projections = $projections;
                }
            }

            if ($needsMarker) {
                if ($isCustomElement && ($hasContainerless || $elDef->containerless)) {
                    // containerless element inside a TC: the element marker was
                    // replaced already; mark nothing (element target = location)
                    $this->replaceByMarker($el, $tcChildContext);
                } else {
                    $this->markAsTarget($el, $tcChildContext);
                }
            }

            $shouldCompileContent = !$isCustomElement
                || (!$elDef->containerless && !$hasContainerless && $processContentResult !== false);
            if ($shouldCompileContent) {
                // a <template>'s children live in ->content, not ->childNodes
                $container = $el->nodeName === 'TEMPLATE' ? $tcContent : $el;
                $child = $container->firstChild;
                while ($child !== null) {
                    $child = $this->compileNode($child, $tcChildContext);
                }
            }

            $tcInstruction->def = new ElementComponentDefinition(
                name: self::generateName(),
                template: $tcContent,
                needsCompile: false,
                instructions: $tcChildContext->rows,
            );

            while ($tcIndex-- > 0) {
                $tcInstruction = $tcInstructions[$tcIndex];
                $nextTcInstruction = $tcInstructions[$tcIndex + 1];
                $tcDefinition = $this->getAttributeDefinition($tcInstruction, $context);
                if ($tcDefinition->linkTarget === $nextTcDefinition->name) {
                    $tcInstruction->linked = true;
                }
                $nextTcDefinition = $tcDefinition;

                $wrapperFragment = $context->factory->document()->createDocumentFragment();
                $wrapperFragment->appendChild($context->marker());
                $wrapperFragment->appendChild($context->comment('au-start'));
                $wrapperFragment->appendChild($context->comment('au-end'));

                $tcInstruction->def = new ElementComponentDefinition(
                    name: self::generateName(),
                    template: $wrapperFragment,
                    needsCompile: false,
                    instructions: [[$nextTcInstruction]],
                );
            }

            $context->rows[] = [$tcInstruction];
        } else {
            if ($instructions !== null) {
                $context->rows[] = $instructions;
            }

            if ($processContentResult !== false) {
                $projections = $this->extractProjections($el, $isCustomElement, $isShadowDom, $elName, $context);
                if ($projections !== null && $elementInstruction !== null) {
                    $elementInstruction->projections = $projections;
                }
            }

            if ($needsMarker) {
                if ($isCustomElement && ($hasContainerless || $elDef->containerless)) {
                    $this->replaceByMarker($el, $context);
                } else {
                    $this->markAsTarget($el, $context);
                }
            }

            $shouldCompileContent = !$isCustomElement
                || (!$elDef->containerless && !$hasContainerless && $processContentResult !== false);
            if ($shouldCompileContent && $el->childNodes->length > 0) {
                $child = $el->firstChild;
                while ($child !== null) {
                    $child = $this->compileNode($child, $context);
                }
            }
        }

        return $nextSibling;
    }

    /**
     * @param list<AttrSyntax> $captures
     * @return array{tc: ?list<HydrateTemplateControllerInstruction>, attrs: ?list<HydrateAttributeInstruction>, bindables: ?list<Instruction>, plain: ?list<Instruction>, containerless: bool}
     */
    private function classifyAttributes(
        \Dom\Element $el,
        ?ElementComponentDefinition $elDef,
        array &$captures,
        CompilationContext $context,
        bool $generateStaticAttrInstructions = false,
    ): array {
        $isCustomElement = $elDef !== null;
        $capture = $elDef->capture ?? false;
        $hasCaptureFilter = is_callable($capture);

        $tcInstructions = null;
        $attrInstructions = null;
        $elBindableInstructions = null;
        $plainAttrInstructions = null;
        $hasContainerless = false;

        $attrs = $el->attributes;
        for ($i = 0, $ii = $attrs->length; $i < $ii; ++$i) {
            /** @var \Dom\Attr $attr */
            $attr = $attrs->item($i);
            $attrName = $attr->name;
            $attrValue = $attr->value;

            if ($attrName === 'as-element' || $attrName === 'containerless') {
                if (!$this->debug) {
                    $el->removeAttribute($attrName);
                    --$i;
                    --$ii;
                }
                $hasContainerless = $hasContainerless || $attrName === 'containerless';
                continue;
            }

            $attrSyntax = $context->attrParser->parse($attrName, $attrValue);
            $bindingCommand = $context->getCommand($attrSyntax);
            $realAttrTarget = $attrSyntax->target;
            $realAttrValue = $attrSyntax->rawValue;

            $removeAttr = function () use ($el, $attrName, &$i, &$ii): void {
                if (!$this->debug) {
                    $el->removeAttribute($attrName);
                    --$i;
                    --$ii;
                }
            };

            // captured attributes
            if ($capture !== false && (!$hasCaptureFilter || ($capture)($realAttrTarget))) {
                if ($bindingCommand !== null && $bindingCommand->ignoreAttr) {
                    $removeAttr();
                    $captures[] = $attrSyntax;
                    continue;
                }

                $canCapture = $realAttrTarget !== 'au-slot'
                    && $realAttrTarget !== 'slot'
                    && (($spreadIndex = strpos($realAttrTarget, '...')) === false
                        || ($spreadIndex === 0 && $realAttrTarget === '...$attrs'));
                if ($canCapture) {
                    $bindablesInfo = $elDef !== null ? $context->getBindables($elDef) : null;
                    if (!isset($bindablesInfo->attrs[$realAttrTarget])
                        && !(($context->findAttr($realAttrTarget))->isTemplateController ?? false)) {
                        $removeAttr();
                        $captures[] = $attrSyntax;
                        continue;
                    }
                }
            }

            // ...$attrs
            if ($realAttrTarget === '...$attrs') {
                $plainAttrInstructions ??= [];
                $plainAttrInstructions[] = new SpreadTransferedBindingInstruction();
                $removeAttr();
                continue;
            }

            // ignoreAttr commands (class/style/attr)
            if ($bindingCommand !== null && $bindingCommand->ignoreAttr) {
                $plainAttrInstructions ??= [];
                $plainAttrInstructions[] = $bindingCommand->build(
                    new CommandBuildInfo($el, $attrSyntax, null, null),
                    $this->exprParser,
                    $this->attrMapper,
                );
                $removeAttr();
                continue;
            }

            // ...$bindables / ...propName spreads
            if (str_starts_with($realAttrTarget, '...')) {
                $spreadTarget = substr($realAttrTarget, 3);
                if ($isCustomElement && $spreadTarget !== '$element') {
                    $elBindableInstructions ??= [];
                    $elBindableInstructions[] = new SpreadValueBindingInstruction(
                        target: '$bindables',
                        from: $spreadTarget === '$bindables' ? $realAttrValue : $spreadTarget,
                    );
                    $removeAttr();
                    continue;
                }
                throw TemplateCompilerException::create(TemplateCompilerError::NoReservedSpreadSyntax, $realAttrTarget);
            }

            // custom element bindables
            if ($isCustomElement) {
                $bindablesInfo = $context->getBindables($elDef);
                $bindable = $bindablesInfo->attrs[$realAttrTarget] ?? null;
                if ($bindable !== null) {
                    if ($bindingCommand === null) {
                        $expr = $this->exprParser->parse($realAttrValue, ExpressionType::Interpolation);
                        $elBindableInstructions ??= [];
                        $elBindableInstructions[] = $expr === null
                            ? new SetPropertyInstruction($realAttrValue, $bindable->name)
                            : new InterpolationInstruction($expr, $bindable->name);
                    } else {
                        $elBindableInstructions ??= [];
                        $elBindableInstructions[] = $bindingCommand->build(
                            new CommandBuildInfo($el, $attrSyntax, $bindable, $elDef),
                            $this->exprParser,
                            $this->attrMapper,
                        );
                    }
                    $removeAttr();
                    continue;
                }

                if ($realAttrTarget === '$bindables') {
                    if ($bindingCommand !== null) {
                        $instruction = $bindingCommand->build(
                            new CommandBuildInfo($el, $attrSyntax, null, null),
                            $this->exprParser,
                            $this->attrMapper,
                        );
                        $elBindableInstructions ??= [];
                        $elBindableInstructions[] = $instruction;
                    }
                    $removeAttr();
                    continue;
                }
            }

            if ($realAttrTarget === '$bindables') {
                throw TemplateCompilerException::create(TemplateCompilerError::NoReservedBindable, $el->nodeName, $realAttrTarget, $realAttrValue);
            }

            // custom attributes & template controllers
            $attrDef = $context->findAttr($realAttrTarget);
            if ($attrDef !== null) {
                $attrBindableInstructions = $this->compileCustomAttributeBindables(
                    $el, $attrDef, $attrSyntax, $realAttrValue, $bindingCommand, $context,
                    treatEmptyAsNoBinding: true,
                );
                $removeAttr();
                if ($attrDef->isTemplateController) {
                    $tcInstructions ??= [];
                    $tcInstructions[] = new HydrateTemplateControllerInstruction(
                        res: $this->resolveResources ? $attrDef : $attrDef->name,
                        def: null,
                        props: $attrBindableInstructions,
                    );
                } else {
                    $attrInstructions ??= [];
                    $attrInstructions[] = new HydrateAttributeInstruction(
                        res: $this->resolveResources ? $attrDef : $attrDef->name,
                        alias: $attrDef->aliases !== [] && in_array($realAttrTarget, $attrDef->aliases, true) ? $realAttrTarget : null,
                        props: $attrBindableInstructions,
                    );
                }
                continue;
            }

            // plain attributes
            if ($bindingCommand === null) {
                $expr = $this->exprParser->parse($realAttrValue, ExpressionType::Interpolation);
                if ($expr !== null) {
                    $removeAttr();
                    $plainAttrInstructions ??= [];
                    $plainAttrInstructions[] = new InterpolationInstruction(
                        from: $expr,
                        to: $this->attrMapper->map($el, $realAttrTarget) ?? camelCase($realAttrTarget),
                    );
                } elseif ($generateStaticAttrInstructions) {
                    $plainAttrInstructions ??= [];
                    match ($attrName) {
                        'class' => $plainAttrInstructions[] = new SetClassAttributeInstruction($realAttrValue),
                        'style' => $plainAttrInstructions[] = new SetStyleAttributeInstruction($realAttrValue),
                        default => $plainAttrInstructions[] = new SetAttributeInstruction($realAttrValue, $attrName),
                    };
                }
                continue;
            }

            $plainAttrInstructions ??= [];
            $plainAttrInstructions[] = $bindingCommand->build(
                new CommandBuildInfo($el, $attrSyntax, null, null),
                $this->exprParser,
                $this->attrMapper,
            );
            $removeAttr();
        }

        return [
            'tc' => $tcInstructions,
            'attrs' => $attrInstructions,
            'bindables' => $elBindableInstructions,
            'plain' => $plainAttrInstructions,
            'containerless' => $hasContainerless,
        ];
    }

    private function compileText(\Dom\Text $node, CompilationContext $context): ?\Dom\Node
    {
        $parent = $node->parentNode;
        if ($parent === null) {
            return $node->nextSibling;
        }
        $expr = $this->exprParser->parse((string) $node->textContent, ExpressionType::Interpolation);
        $next = $node->nextSibling;
        if ($expr instanceof Interpolation) {
            $parts = $expr->parts;
            $expressions = $expr->expressions;

            if (($part = $parts[0] ?? '') !== '') {
                $parent->insertBefore($context->text($part), $node);
            }
            foreach ($expressions as $i => $expression) {
                $parent->insertBefore($context->marker(), $node);
                // empty text nodes are not cloned by cloneNode(true) in
                // browsers; insert a single space instead
                $parent->insertBefore($context->text(' '), $node);
                if (($part = $parts[$i + 1] ?? '') !== '') {
                    $parent->insertBefore($context->text($part), $node);
                }
                $context->rows[] = [new TextBindingInstruction($expression)];
            }
            $parent->removeChild($node);
        }
        return $next;
    }

    /**
     * Multi-binding custom attribute syntax: `my-attr="prop1: x; prop2.bind: y"`.
     * @return list<Instruction>
     */
    private function compileMultiBindings(
        \Dom\Element $node,
        string $attrRawValue,
        AttributeComponentDefinition $attrDef,
        CompilationContext $context,
    ): array {
        $bindableAttrsInfo = $context->getBindables($attrDef);
        $valueLength = strlen($attrRawValue);
        $instructions = [];

        $attrName = null;
        $attrValue = null;
        $start = 0;

        for ($i = 0; $i < $valueLength; ++$i) {
            $ch = ord($attrRawValue[$i]);

            if ($ch === 0x5C /* \ */) {
                ++$i;
            } elseif ($ch === 0x3A /* : */) {
                $attrName = substr($attrRawValue, $start, $i - $start);

                while (++$i < $valueLength && ord($attrRawValue[$i]) <= 0x20) {
                }
                $start = $i;

                for (; $i < $valueLength; ++$i) {
                    $ch = ord($attrRawValue[$i]);
                    if ($ch === 0x5C) {
                        ++$i;
                    } elseif ($ch === 0x3B /* ; */) {
                        $attrValue = substr($attrRawValue, $start, $i - $start);
                        break;
                    }
                }
                if ($attrValue === null) {
                    $attrValue = substr($attrRawValue, $start);
                }

                $attrSyntax = $context->attrParser->parse($attrName, $attrValue);
                $command = $context->getCommand($attrSyntax);
                $bindable = $bindableAttrsInfo->attrs[$attrSyntax->target] ?? null;
                if ($bindable === null) {
                    throw TemplateCompilerException::create(TemplateCompilerError::BindingToNonBindable, $attrSyntax->target, $attrDef->name);
                }
                if ($command === null) {
                    $expr = $this->exprParser->parse($attrValue, ExpressionType::Interpolation);
                    $instructions[] = $expr === null
                        ? new SetPropertyInstruction($attrValue, $bindable->name)
                        : new InterpolationInstruction($expr, $bindable->name);
                } else {
                    $instructions[] = $command->build(
                        new CommandBuildInfo($node, $attrSyntax, $bindable, $attrDef),
                        $this->exprParser,
                        $this->attrMapper,
                    );
                }

                while ($i < $valueLength && ++$i < $valueLength && ord($attrRawValue[$i]) <= 0x20) {
                }
                $start = $i;
                $attrName = null;
                $attrValue = null;
            }
        }

        return $instructions;
    }

    /**
     * Extract `<template as-custom-element>` local templates from the root fragment.
     */
    private function compileLocalElement(\Dom\DocumentFragment $root, CompilationContext $context): void
    {
        $elName = $context->root->def->name;
        $localTemplates = [];
        foreach ($root->childNodes as $child) {
            if ($child instanceof \Dom\Element && $child->nodeName === 'TEMPLATE' && $child->hasAttribute('as-custom-element')) {
                $localTemplates[] = $child;
            }
        }
        $numLocalTemplates = count($localTemplates);
        if ($numLocalTemplates === 0) {
            return;
        }
        if ($numLocalTemplates === $root->childElementCount) {
            throw TemplateCompilerException::create(TemplateCompilerError::TemplateOnlyContainsLocalTemplates, $elName);
        }

        $localTemplateNames = [];
        $localDefs = [];

        foreach ($localTemplates as $localTemplate) {
            $name = $localTemplate->getAttribute('as-custom-element');
            if ($name === null || $name === '') {
                throw TemplateCompilerException::create(TemplateCompilerError::LocalElementNameEmpty, $elName);
            }
            if (isset($localTemplateNames[$name])) {
                throw TemplateCompilerException::create(TemplateCompilerError::DuplicateLocalElementName, $name, $elName);
            }
            $localTemplateNames[$name] = true;
            $localTemplate->removeAttribute('as-custom-element');

            // bindable declarations
            $content = $this->templateFactory->templateContent($localTemplate);
            $bindables = $this->readBindableElements($content, $name);

            // the local template keeps its markup as a string template so it
            // compiles lazily with its own (dependency-augmented) container.
            // Serialize the de-bindabled fragment, not innerHTML: the removed
            // <bindable> elements must not reach the output.
            $markup = '';
            $doc = $localTemplate->ownerDocument;
            if ($doc === null) {
                continue;
            }
            foreach ($content->childNodes as $node) {
                $markup .= $doc instanceof \Dom\HTMLDocument ? $doc->saveHtml($node) : '';
            }
            $localDefs[] = new ElementComponentDefinition(
                name: $name,
                type: \Aurelia\RuntimeHtml\HtmlOnlyElement::class,
                template: $markup,
                bindables: $bindables,
                templateFile: $context->root->def->templateFile,
            );

            $root->removeChild($localTemplate);
        }

        // local elements can see each other plus all dependencies of the
        // owning definition
        $compilationDeps = $context->root->def->dependencies;
        if ($context->root->def->type !== null) {
            $compilationDeps[] = $context->root->def->type;
        }
        foreach ($localDefs as $i => $def) {
            $others = $localDefs;
            array_splice($others, $i, 1);
            $def->dependencies = [...$compilationDeps, ...$others];
            $context->deps[] = $def;
            // make the local element resolvable during this same compile
            // (aurelia-core registers local dep Types on the compile container)
            $context->resourceResolver->registerLocalDependency($context->container, $def);
        }
    }

    /**
     * `<import from>` handling: `./x.html` files resolve relative to the
     * importing template's file; other values are PHP class-strings.
     */
    private function compileImports(\Dom\DocumentFragment $root, CompilationContext $context, ElementComponentDefinition $definition): void
    {
        $imports = [];
        foreach ($root->childNodes as $child) {
            if ($child instanceof \Dom\Element && $child->nodeName === 'IMPORT') {
                $imports[] = $child;
            }
        }
        foreach ($imports as $import) {
            $from = $import->getAttribute('from') ?? '';
            $import->parentNode?->removeChild($import);

            if (str_starts_with($from, './') || str_starts_with($from, '../')) {
                $basePath = $definition->templateFile !== null
                    ? dirname($definition->templateFile)
                    : ($definition->type !== null ? self::classDir($definition->type) : null);
                if ($basePath === null) {
                    throw TemplateCompilerException::create(TemplateCompilerError::ImportWithoutBasePath, $from);
                }
                $this->importFile($context, $from, $basePath . '/' . $from);
            } elseif (str_starts_with($from, '/')) {
                // absolute paths resolve regardless of the template's origin
                $this->importFile($context, $from, $from);
            } elseif (class_exists($from)) {
                $context->deps[] = $from;
                $context->resourceResolver->registerLocalDependency($context->container, $from);
            } else {
                throw TemplateCompilerException::create(TemplateCompilerError::ImportNotResolvable, $from);
            }
        }
    }

    private function importFile(CompilationContext $context, string $from, string $path): void
    {
        $real = realpath($path);
        if ($real === false || !is_file($real)) {
            throw TemplateCompilerException::create(TemplateCompilerError::ImportFileNotFound, $from, $path);
        }
        $htmlName = strtolower((string) pathinfo($real, PATHINFO_FILENAME));
        $markup = (string) file_get_contents($real);
        $bindables = [];
        if (stripos($markup, '<bindable') !== false) {
            $fragment = $this->templateFactory->parseFragment($markup);
            $bindables = $this->readBindableElements($fragment, $htmlName);
            $markup = $this->serializeFragment($fragment);
        }
        $importedDef = new ElementComponentDefinition(
            name: $htmlName,
            type: \Aurelia\RuntimeHtml\HtmlOnlyElement::class,
            template: $markup,
            bindables: $bindables,
            templateFile: $real,
        );
        $context->deps[] = $importedDef;
        $context->resourceResolver->registerLocalDependency($context->container, $importedDef);
    }

    /**
     * Extract `<bindable>` declarations from an HTML-only element's
     * content (local `<template as-custom-element>` and `<import>`-ed
     * `.html` files alike): port of the local-element bindable scan —
     * `name`/`property` required, `attribute` and `mode` optional, the
     * elements are removed from the markup.
     *
     * @return array<string, BindableDefinition>
     */
    private function readBindableElements(\Dom\DocumentFragment $content, string $elName): array
    {
        $bindableEls = [];
        $this->collectElements($content, 'BINDABLE', $bindableEls);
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
    private function collectElements(\Dom\Node $node, string $nodeName, array &$out): void
    {
        foreach ($node->childNodes as $child) {
            if (!$child instanceof \Dom\Element) {
                continue;
            }
            if ($child->nodeName === $nodeName) {
                $out[] = $child;
            }
            $this->collectElements($child, $nodeName, $out);
        }
    }

    private function serializeFragment(\Dom\DocumentFragment $fragment): string
    {
        $doc = $fragment->ownerDocument;
        $markup = '';
        foreach ($fragment->childNodes as $node) {
            $markup .= $doc instanceof \Dom\HTMLDocument ? $doc->saveHtml($node) : '';
        }
        return $markup;
    }

    /**
     * @param class-string $class
     */
    private static function classDir(string $class): ?string
    {
        try {
            $file = (new \ReflectionClass($class))->getFileName();
            return $file === false ? null : dirname($file);
        } catch (\ReflectionException) {
            return null;
        }
    }

    /** @param list<Instruction>|null $instructions */
    private function shouldReorderAttrs(\Dom\Element $el, ?array $instructions): bool
    {
        static $orderSensitiveInputType = ['checkbox' => 1, 'radio' => 1];
        $nodeName = $el->nodeName;
        if ($nodeName === 'INPUT' && isset($orderSensitiveInputType[$el->getAttribute('type') ?? ''])) {
            return true;
        }
        if ($nodeName === 'SELECT' && (
            $el->hasAttribute('multiple')
            || array_any($instructions ?? [], static fn ($i) => ($i instanceof PropertyBindingInstruction || $i instanceof InterpolationInstruction) && $i->to === 'multiple')
        )) {
            return true;
        }
        return false;
    }

    /**
     * @param list<Instruction> $instructions
     */
    private function reorderAttrs(\Dom\Element $el, array $instructions): void
    {
        if ($el->nodeName === 'INPUT') {
            $modelOrValueOrMatcherIndex = null;
            $checkedIndex = null;
            $found = 0;
            foreach ($instructions as $i => $instruction) {
                if ($found >= 3) {
                    break;
                }
                if (!($instruction instanceof PropertyBindingInstruction || $instruction instanceof InterpolationInstruction)) {
                    continue;
                }
                switch ($instruction->to) {
                    case 'model':
                    case 'value':
                    case 'matcher':
                        $modelOrValueOrMatcherIndex = $i;
                        $found++;
                        break;
                    case 'checked':
                        $checkedIndex = $i;
                        $found++;
                        break;
                }
            }
            if ($checkedIndex !== null && $modelOrValueOrMatcherIndex !== null && $checkedIndex < $modelOrValueOrMatcherIndex) {
                [$instructions[$modelOrValueOrMatcherIndex], $instructions[$checkedIndex]] = [$instructions[$checkedIndex], $instructions[$modelOrValueOrMatcherIndex]];
            }
        } elseif ($el->nodeName === 'SELECT') {
            $valueIndex = 0;
            $multipleIndex = 0;
            $found = 0;
            foreach ($instructions as $i => $instruction) {
                if ($found >= 2) {
                    break;
                }
                if (!($instruction instanceof PropertyBindingInstruction || $instruction instanceof InterpolationInstruction)) {
                    continue;
                }
                if ($instruction->to === 'multiple') {
                    $multipleIndex = $i;
                    $found++;
                } elseif ($instruction->to === 'value') {
                    $valueIndex = $i;
                    $found++;
                    if ($found === 2 && $valueIndex < $multipleIndex) {
                        [$instructions[$multipleIndex], $instructions[$valueIndex]] = [$instructions[$valueIndex], $instructions[$multipleIndex]];
                    }
                }
            }
        }
    }

    private function markAsTarget(\Dom\Element $el, CompilationContext $context): \Dom\Element
    {
        $el->parentNode?->insertBefore($context->marker(), $el);
        return $el;
    }

    /**
     * Replace a node with `<!--au--><!--au-start--><!--au-end-->` markers.
     */
    private function replaceByMarker(\Dom\Node $node, CompilationContext $context): \Dom\Comment|\Dom\Node
    {
        if ($node instanceof \Dom\Comment && $node->textContent === 'au') {
            return $node;
        }
        $parent = $node->parentNode;
        if ($parent === null) {
            return $node;
        }
        $marker = $context->marker();
        $parent->insertBefore($marker, $node);
        $parent->insertBefore($context->comment('au-start'), $node);
        $parent->insertBefore($context->comment('au-end'), $node);
        $parent->removeChild($node);
        return $marker;
    }

    /**
     * @return list<Instruction>
     */
    private function compileCustomAttributeBindables(
        \Dom\Element $node,
        AttributeComponentDefinition $attrDef,
        AttrSyntax $attrSyntax,
        string $attrValue,
        ?BindingCommandInterface $bindingCommand,
        CompilationContext $context,
        bool $treatEmptyAsNoBinding,
    ): array {
        $bindablesInfo = $context->getBindables($attrDef);

        $isMultiBindings = !$attrDef->noMultiBindings
            && $bindingCommand === null
            && self::hasInlineBindings($attrValue);
        if ($isMultiBindings) {
            return $this->compileMultiBindings($node, $attrValue, $attrDef, $context);
        }

        $primaryBindable = $bindablesInfo->primary;

        if ($bindingCommand === null) {
            $expr = $this->exprParser->parse($attrValue, ExpressionType::Interpolation);
            if ($expr === null) {
                if ($treatEmptyAsNoBinding && $attrValue === '') {
                    return [];
                }
                return [new SetPropertyInstruction($attrValue, $primaryBindable->name ?? 'value')];
            }
            return [new InterpolationInstruction($expr, $primaryBindable->name ?? 'value')];
        }

        return [$bindingCommand->build(
            new CommandBuildInfo($node, $attrSyntax, $primaryBindable, $attrDef),
            $this->exprParser,
            $this->attrMapper,
        )];
    }

    /**
     * Extract [au-slot] projections from a custom element's children.
     * @return array<string, ElementComponentDefinition>|null
     */
    private function extractProjections(
        \Dom\Element $el,
        bool $isCustomElement,
        bool $isShadowDom,
        string $elName,
        CompilationContext $context,
    ): ?array {
        $child = $el->firstChild;
        $slotTemplateRecord = null;

        while ($child !== null) {
            $targetSlot = $child instanceof \Dom\Element ? $child->getAttribute('au-slot') : null;
            $targetSlot = $targetSlot === '' ? null : $targetSlot;
            $hasAuSlot = $targetSlot !== null || ($child instanceof \Dom\Element && $child->hasAttribute('au-slot')) || ($isCustomElement && !$isShadowDom);
            $next = $child->nextSibling;
            if ($hasAuSlot) {
                if (!$isCustomElement) {
                    throw TemplateCompilerException::create(TemplateCompilerError::AuSlotOnNonElement, $targetSlot, $elName);
                }
                if ($child instanceof \Dom\Element) {
                    $child->removeAttribute('au-slot');
                }
                $isEmptyTextNode = $child instanceof \Dom\Text && trim((string) $child->textContent) === '';
                if (!$isEmptyTextNode) {
                    $slotTemplateRecord ??= [];
                    $slotTemplateRecord[$targetSlot ?? 'default'] ??= [];
                    $slotTemplateRecord[$targetSlot ?? 'default'][] = $child;
                }
                $el->removeChild($child);
            }
            $child = $next;
        }

        if ($slotTemplateRecord === null) {
            return null;
        }

        $projections = [];
        foreach ($slotTemplateRecord as $targetSlot => $slotTemplates) {
            $fragment = $context->factory->document()->createDocumentFragment();
            foreach ($slotTemplates as $slotTemplate) {
                if ($slotTemplate instanceof \Dom\Element && $slotTemplate->nodeName === 'TEMPLATE') {
                    if ($slotTemplate->attributes->length > 0) {
                        $fragment->appendChild($slotTemplate);
                    } else {
                        $content = $this->templateFactory->templateContent($slotTemplate);
                        while (($c = $content->firstChild) !== null) {
                            $fragment->appendChild($c);
                        }
                    }
                } else {
                    $fragment->appendChild($slotTemplate);
                }
            }

            $projectionContext = $context->createChild();
            $this->compileNode($fragment, $projectionContext);
            $projections[$targetSlot] = new ElementComponentDefinition(
                name: self::generateName(),
                template: $fragment,
                needsCompile: false,
                instructions: $projectionContext->rows,
            );
        }

        return $projections;
    }

    private function getAttributeDefinition(HydrateTemplateControllerInstruction $instruction, CompilationContext $context): AttributeComponentDefinition
    {
        if (is_string($instruction->res)) {
            $def = $context->findAttr($instruction->res);
            assert($def !== null);
            return $def;
        }
        return $instruction->res;
    }

    private static function hasInlineBindings(string $rawValue): bool
    {
        $len = strlen($rawValue);
        for ($i = 0; $i < $len; ++$i) {
            $ch = ord($rawValue[$i]);
            if ($ch === 0x5C /* \ */) {
                ++$i;
            } elseif ($ch === 0x3A /* : */) {
                return true;
            } elseif ($ch === 0x24 /* $ */ && ($rawValue[$i + 1] ?? '') === '{') {
                return false;
            }
        }
        return false;
    }
}
