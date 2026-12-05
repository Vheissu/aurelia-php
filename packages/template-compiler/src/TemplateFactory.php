<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * HTML5 fragment parsing backed by Dom\HTMLDocument.
 *
 * PHP's Dom extension does not expose `HTMLTemplateElement->content`:
 * children of a parsed `<template>` are reachable only through `innerHTML`.
 * This factory therefore:
 *  - parses fragments inside a context element (`<div>` by default) chosen
 *    so table-context elements (`<tr>`, `<td>`, ...) survive;
 *  - materialises `<template>` contents by re-parsing `innerHTML`.
 *
 * Markup that must survive table context is detected from the first
 * element tag in the input.
 */
final class TemplateFactory
{
    /**
     * @var array<string, \Dom\DocumentFragment>
     */
    private array $markupCache = [];

    public function __construct(
        private readonly \Dom\HTMLDocument $document,
    ) {
    }

    public function document(): \Dom\HTMLDocument
    {
        return $this->document;
    }

    /**
     * Parse a markup string into a fragment. Returned fragment is always a
     * fresh parse result (callers may mutate it).
     */
    public function parseFragment(string $markup): \Dom\DocumentFragment
    {
        $context = self::contextFor($markup);
        $ctx = $this->document->createElement($context);
        $ctx->innerHTML = $markup;
        $fragment = $this->document->createDocumentFragment();
        if ($context === 'table' && self::startsWithTag($markup, 'tr')) {
            // <table>.innerHTML wraps <tr> in an implied <tbody>; unwrap it.
            $tbody = $ctx->firstElementChild;
            if ($tbody !== null && $tbody->nodeName === 'TBODY') {
                $this->moveChildren($tbody, $fragment);
                return $fragment;
            }
        }
        $this->moveChildren($ctx, $fragment);
        return $fragment;
    }

    /**
     * The fragment behind a parsed `<template>` element: children are not
     * reachable via childNodes in PHP's Dom API, so re-parse innerHTML.
     */
    public function templateContent(\Dom\Element $template): \Dom\DocumentFragment
    {
        return $this->parseFragment($template->innerHTML);
    }

    /**
     * Parse markup once per unique string and cache the result. The cached
     * fragment is the canonical "compiled" owner; callers receive clones.
     */
    public function cached(string $markup): \Dom\DocumentFragment
    {
        return $this->markupCache[$markup] ??= $this->parseFragment($markup);
    }

    public function createTemplate(): \Dom\Element
    {
        return $this->document->createElement('template');
    }

    public function createMarker(): \Dom\Comment
    {
        return $this->document->createComment('au');
    }

    /**
     * Move (not clone) all children of $from into $to.
     */
    public function moveChildren(\Dom\Node $from, \Dom\Node $to): void
    {
        while (($child = $from->firstChild) !== null) {
            $to->appendChild($child);
        }
    }

    /**
     * Pick a parsing context element for the markup's leading tag so the
     * HTML5 parser doesn't discard table-context fragments.
     */
    public static function contextFor(string $markup): string
    {
        if (!preg_match('/<\s*([a-zA-Z][a-zA-Z0-9\-]*)/', self::stripLeadingTrivia($markup), $m)) {
            return 'div';
        }
        return match (strtolower($m[1])) {
            'td', 'th' => 'tr',
            'tr' => 'table',
            'tbody', 'thead', 'tfoot', 'caption', 'colgroup', 'col' => 'table',
            'option', 'optgroup' => 'select',
            default => 'div',
        };
    }

    private static function startsWithTag(string $markup, string $tag): bool
    {
        return (bool) preg_match('/^\s*<\s*' . preg_quote($tag, '/') . '[\s>\/]/i', $markup);
    }

    private static function stripLeadingTrivia(string $markup): string
    {
        return (string) preg_replace('/^(<!--.*?-->|\s)+/s', '', $markup);
    }
}
