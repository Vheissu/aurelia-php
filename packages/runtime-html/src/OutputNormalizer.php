<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Strips compiler artifacts from rendered output: `<!--au-->` markers and
 * `<!--au-start-->`/`<!--au-end-->` render-location comments. User HTML
 * comments are preserved.
 */
final class OutputNormalizer
{
    public static function clean(\Dom\Node $root): void
    {
        self::stripMarkers($root);
    }

    private static function stripMarkers(\Dom\Node $node): void
    {
        for ($child = $node->firstChild; $child !== null;) {
            $next = $child->nextSibling;
            if ($child instanceof \Dom\Comment
                && ($child->textContent === 'au' || $child->textContent === 'au-start' || $child->textContent === 'au-end')) {
                $node->removeChild($child);
            } else {
                self::stripMarkers($child);
            }
            $child = $next;
        }
    }

    /**
     * Serialize a node and its descendants to HTML, markers stripped.
     */
    public static function serialize(\Dom\Node $node): string
    {
        self::clean($node);
        if ($node instanceof \Dom\HTMLDocument) {
            return $node->saveHtml();
        }
        if ($node instanceof \Dom\Element) {
            return $node->innerHTML;
        }
        if ($node instanceof \Dom\DocumentFragment) {
            $out = '';
            foreach ($node->childNodes as $child) {
                $out .= $node->ownerDocument instanceof \Dom\HTMLDocument
                    ? $node->ownerDocument->saveHtml($child)
                    : $child->textContent;
            }
            return $out;
        }
        return $node->textContent ?? '';
    }
}
