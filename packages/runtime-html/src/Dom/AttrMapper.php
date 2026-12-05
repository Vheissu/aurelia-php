<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Dom;

use Aurelia\TemplateCompiler\AttrMapperInterface;
use Aurelia\TemplateCompiler\TemplateCompilerError;
use Aurelia\TemplateCompiler\TemplateCompilerException;
use function Aurelia\Kernel\kebabCase;

/**
 * Attribute-name -> DOM-property mapper, ported from
 * runtime-html/compiler/attribute-mapper.ts (SVG analysis omitted).
 */
final class AttrMapper implements AttrMapperInterface
{
    /** @var array<string, array<string, string>> */
    private array $tagAttrMap = [];

    /** @var array<string, string> */
    private array $globalAttrMap = [];

    /** @var list<callable(\Dom\Element, string): bool> */
    private array $twoWayPredicates = [];

    public function __construct()
    {
        $this->useMapping([
            'LABEL' => ['for' => 'htmlFor'],
            'IMG' => ['usemap' => 'useMap'],
            'INPUT' => [
                'maxlength' => 'maxLength',
                'minlength' => 'minLength',
                'formaction' => 'formAction',
                'formenctype' => 'formEncType',
                'formmethod' => 'formMethod',
                'formnovalidate' => 'formNoValidate',
                'formtarget' => 'formTarget',
                'inputmode' => 'inputMode',
            ],
            'TEXTAREA' => ['maxlength' => 'maxLength'],
            'TD' => ['rowspan' => 'rowSpan', 'colspan' => 'colSpan'],
            'TH' => ['rowspan' => 'rowSpan', 'colspan' => 'colSpan'],
        ]);
        $this->useGlobalMapping([
            'accesskey' => 'accessKey',
            'contenteditable' => 'contentEditable',
            'tabindex' => 'tabIndex',
            'textcontent' => 'textContent',
            'innerhtml' => 'innerHTML',
            'scrolltop' => 'scrollTop',
            'scrollleft' => 'scrollLeft',
            'readonly' => 'readOnly',
        ]);
    }

    /**
     * @param array<string, array<string, string>> $config
     */
    public function useMapping(array $config): void
    {
        foreach ($config as $tagName => $newAttrMapping) {
            $tagName = strtoupper($tagName);
            foreach ($newAttrMapping as $attr => $prop) {
                if (isset($this->tagAttrMap[$tagName][$attr])) {
                    throw TemplateCompilerException::create(TemplateCompilerError::AttrMapperDuplicateMapping, $attr, $tagName);
                }
                $this->tagAttrMap[$tagName][$attr] = $prop;
            }
        }
    }

    /**
     * @param array<string, string> $config
     */
    public function useGlobalMapping(array $config): void
    {
        foreach ($config as $attr => $prop) {
            if (isset($this->globalAttrMap[$attr])) {
                throw TemplateCompilerException::create(TemplateCompilerError::AttrMapperDuplicateMapping, $attr, '*');
            }
            $this->globalAttrMap[$attr] = $prop;
        }
    }

    /**
     * @param callable(\Dom\Element, string): bool $fn
     */
    public function useTwoWay(callable $fn): void
    {
        $this->twoWayPredicates[] = $fn;
    }

    public function isTwoWay(\Dom\Element $node, string $attrName): bool
    {
        if (self::shouldDefaultToTwoWay($node, $attrName)) {
            return true;
        }
        foreach ($this->twoWayPredicates as $fn) {
            if ($fn($node, $attrName)) {
                return true;
            }
        }
        return false;
    }

    public function map(\Dom\Element $node, string $attr): ?string
    {
        return $this->tagAttrMap[$node->nodeName][$attr]
            ?? $this->globalAttrMap[$attr]
            ?? (self::isDataAttribute($attr) ? $attr : null);
    }

    /**
     * The inverse of map(): property name -> attribute name for writing
     * bound properties back to attributes.
     */
    public function inverseMap(\Dom\Element $node, string $prop): ?string
    {
        foreach ($this->tagAttrMap[$node->nodeName] ?? [] as $attr => $p) {
            if ($p === $prop) {
                return $attr;
            }
        }
        foreach ($this->globalAttrMap as $attr => $p) {
            if ($p === $prop) {
                return $attr;
            }
        }
        return null;
    }

    private static function isDataAttribute(string $attr): bool
    {
        return str_starts_with($attr, 'data-') || str_starts_with($attr, 'aria-');
    }

    private static function shouldDefaultToTwoWay(\Dom\Element $element, string $attr): bool
    {
        switch ($element->nodeName) {
            case 'INPUT':
                $type = strtolower((string) ($element->getAttribute('type') ?? ''));
                if ($type === 'checkbox' || $type === 'radio') {
                    return $attr === 'checked';
                }
                return in_array($attr, ['value', 'files', 'value-as-number', 'value-as-date'], true);
            case 'TEXTAREA':
            case 'SELECT':
                return $attr === 'value';
            default:
                switch ($attr) {
                    case 'textcontent':
                    case 'innerhtml':
                        return $element->hasAttribute('contenteditable');
                    case 'scrolltop':
                    case 'scrollleft':
                        return true;
                    default:
                        return false;
                }
        }
    }
}
