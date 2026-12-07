<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

/**
 * Default DOM-based markup sanitizer for `| sanitize`: removes
 * script/style/iframe/object/embed elements, `on*` attributes and
 * `javascript:`/`data:` URLs.
 */
final class HtmlSanitizer
{
    /** @var list<string> */
    private const array FORBIDDEN_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'base', 'meta', 'link', 'applet'];

    private static ?\Dom\HTMLDocument $doc = null;

    public function sanitize(mixed $markup): mixed
    {
        if ($markup === null || !is_string($markup) || trim($markup) === '') {
            return $markup;
        }
        self::$doc ??= \Dom\HTMLDocument::createEmpty();
        $doc = self::$doc;
        $ctx = $doc->createElement('div');
        $ctx->innerHTML = $markup;
        self::clean($ctx);
        return $ctx->innerHTML;
    }

    private static function clean(\Dom\Node $node): void
    {
        for ($child = $node->firstChild; $child !== null;) {
            $next = $child->nextSibling;
            if ($child instanceof \Dom\Element) {
                if (in_array(strtolower($child->nodeName), self::FORBIDDEN_TAGS, true)) {
                    $node->removeChild($child);
                } else {
                    // strip on* attributes and javascript:/data: urls
                    $remove = [];
                    foreach ($child->attributes as $attr) {
                        $name = strtolower($attr->nodeName);
                        if (str_starts_with($name, 'on') || $name === 'srcdoc') {
                            $remove[] = $attr->nodeName;
                        } elseif (in_array($name, ['href', 'src', 'xlink:href', 'formaction', 'action', 'poster', 'background'], true)) {
                            $v = preg_replace('/[\x00-\x20\x7f]+/', '', strtolower($attr->nodeValue ?? ''));
                            if ($v !== null && (str_starts_with($v, 'javascript:') || str_starts_with($v, 'data:') || str_starts_with($v, 'vbscript:'))) {
                                $remove[] = $attr->nodeName;
                            }
                        }
                    }
                    foreach ($remove as $name) {
                        $child->removeAttribute($name);
                    }
                    self::clean($child);
                }
            }
            $child = $next;
        }
    }
}
