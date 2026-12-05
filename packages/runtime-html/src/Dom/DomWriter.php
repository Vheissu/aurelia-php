<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Dom;

use Aurelia\Runtime\Operators;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\RenderSession;
use function Aurelia\Kernel\camelCase;
use function Aurelia\Kernel\kebabCase;

/**
 * Server-side equivalent of the NodeObserverLocator property writers.
 * Maps bound property writes onto DOM nodes/attributes with the semantics
 * described in the spec: select/option deferred selection, checked
 * semantics with model/matcher, boolean attributes, class/style merging,
 * inverse attribute mapping, null removes.
 */
final class DomWriter
{
    /** @var array<string, true> */
    private const array BOOLEAN_ATTRIBUTES = [
        'disabled' => true, 'checked' => true, 'selected' => true, 'readonly' => true,
        'required' => true, 'multiple' => true, 'hidden' => true, 'autofocus' => true,
        'open' => true, 'novalidate' => true, 'formnovalidate' => true, 'inert' => true,
        'async' => true, 'defer' => true, 'controls' => true, 'loop' => true,
        'muted' => true, 'playsinline' => true, 'reversed' => true, 'ismap' => true,
        'nomodule' => true, 'allowfullscreen' => true, 'default' => true,
    ];

    /**
     * Write a bound value to a DOM property on a node.
     */
    public static function setValue(Controller $controller, \Dom\Node $node, string $prop, mixed $value, bool $asAttribute = false): void
    {
        $session = $controller->session;
        if ($node instanceof \Dom\Text || ($node instanceof \Dom\CharacterData)) {
            $node->data = Operators::stringify($value);
            return;
        }
        if (!$node instanceof \Dom\Element) {
            return;
        }
        $el = $node;
        if ($session !== null) {
            $meta = &$session->meta($el);
        } else {
            $meta = null;
        }

        if ($asAttribute) {
            self::setAttributeValue($el, $prop, $value);
            return;
        }

        switch ($prop) {
            case 'textContent':
            case 'innerText':
                $el->textContent = Operators::stringify($value);
                return;
            case 'innerHTML':
                $el->innerHTML = Operators::stringify($value);
                return;
            case 'model':
                $meta['model'] = $value;
                return;
            case 'matcher':
                $meta['matcher'] = is_callable($value) ? $value : null;
                return;
            case 'value':
                self::writeValueProperty($el, $value, $session, $meta);
                return;
            case 'checked':
                self::writeChecked($el, $value, $meta);
                return;
            case 'class':
                self::mergeClasses($el, $value);
                return;
            case 'style':
                self::mergeStyles($el, $value);
                return;
            case 'selected':
            case 'multiple':
                self::setBooleanAttribute($el, $prop, $value);
                if ($prop === 'multiple' && $el->nodeName === 'SELECT' && is_array($meta) && array_key_exists('value', $meta)) {
                    // re-run pending selection now that multiplicity is known
                    self::flushSelectWithSession($session, $el, $meta['value']);
                }
                return;
        }

        // boolean attribute semantics
        if (isset(self::BOOLEAN_ATTRIBUTES[strtolower($prop)])) {
            self::setBooleanAttribute($el, strtolower($prop), $value);
            return;
        }

        // .attr-ified target or unknown prop: attribute write via inverse mapper
        if ($value === null) {
            $el->removeAttribute(kebabCase($prop));
            return;
        }
        $mapper = $controller->attrMapper();
        $attr = $mapper?->inverseMap($el, $prop) ?? kebabCase($prop);
        $el->setAttribute($attr, self::stringifyAttr($value));
    }

    /**
     * The `value` property: input -> value attribute; textarea -> text
     * content; select -> deferred selection over rendered options.
     * @param array{model?: mixed, matcher?: ?callable, value?: mixed}|null $meta
     */
    private static function writeValueProperty(\Dom\Element $el, mixed $value, ?RenderSession $session, ?array &$meta): void
    {
        switch ($el->nodeName) {
            case 'INPUT':
                $el->setAttribute('value', self::stringifyAttr($value));
                return;
            case 'TEXTAREA':
                $el->textContent = Operators::stringify($value);
                return;
            case 'SELECT':
                if ($meta !== null) {
                    $meta['value'] = $value;
                }
                if ($session !== null) {
                    $session->deferSelect($el, $value);
                }
                return;
            case 'OPTION':
                $meta['value'] = $value;
                $el->setAttribute('value', self::stringifyAttr($value));
                return;
            default:
                $el->setAttribute('value', self::stringifyAttr($value));
        }
    }

    /**
     * checked semantics ported from checked-observer.ts.
     * @param array{model?: mixed, matcher?: ?callable, value?: mixed}|null $meta
     */
    private static function writeChecked(\Dom\Element $el, mixed $value, ?array &$meta): void
    {
        $type = strtolower((string) ($el->getAttribute('type') ?? ''));
        $isRadio = $type === 'radio';
        $elementValue = $meta !== null && array_key_exists('model', $meta)
            ? $meta['model']
            : ($el->getAttribute('value') ?? '');
        $matcher = $meta['matcher'] ?? null;
        $match = static fn ($a, $b): bool => $matcher !== null ? (bool) $matcher($a, $b) : $a === $b;

        if ($isRadio) {
            $checked = $match($value, $elementValue);
        } elseif ($value === true) {
            $checked = true;
        } else {
            $checked = false;
            if (is_array($value)) {
                foreach ($value as $item) {
                    if ($match($item, $elementValue)) {
                        $checked = true;
                        break;
                    }
                }
            } elseif ($value instanceof \Traversable) {
                foreach ($value as $k => $item) {
                    // Set-like: values; Map-like: key => bool
                    $candidate = is_bool($item) ? $k : $item;
                    if ($match($candidate, $elementValue) && (!is_bool($item) || $item === true)) {
                        $checked = true;
                        break;
                    }
                }
            }
        }
        self::setBooleanAttribute($el, 'checked', $checked);
    }

    /**
     * Flush a select using session metadata for option `model` values.
     */
    public static function flushSelectWithSession(RenderSession $session, \Dom\Element $select, mixed $value): void
    {
        $selectMeta = $session->meta($select);
        $matcher = $selectMeta['matcher'] ?? null;
        $match = static fn ($a, $b): bool => $matcher !== null ? (bool) $matcher($a, $b) : $a === $b;
        $multiple = $select->hasAttribute('multiple');
        foreach ($select->querySelectorAll('option') as $option) {
            $optMeta = $session->meta($option);
            $optionValue = array_key_exists('model', $optMeta)
                ? $optMeta['model']
                : (array_key_exists('value', $optMeta)
                    ? $optMeta['value']
                    : ($option->hasAttribute('value') ? $option->getAttribute('value') : $option->textContent));
            $selected = $multiple && is_iterable($value)
                ? self::anyMatch($value, $optionValue, $match)
                : $match($optionValue, $value);
            if ($selected) {
                $option->setAttribute('selected', '');
            } else {
                $option->removeAttribute('selected');
            }
        }
    }

    /** @param iterable<mixed> $values */
    private static function anyMatch(iterable $values, mixed $optionValue, callable $match): bool
    {
        foreach ($values as $item) {
            if ($match($item, $optionValue)) {
                return true;
            }
        }
        return false;
    }

    public static function setBooleanAttribute(\Dom\Element $el, string $attr, mixed $value): void
    {
        if (!Operators::truthy($value)) {
            $el->removeAttribute($attr);
        } else {
            $el->setAttribute($attr, '');
        }
    }

    /**
     * setAttribute with Aurelia semantics: null removes; bool -> presence;
     * everything else stringifies.
     */
    public static function setAttributeValue(\Dom\Element $el, string $attr, mixed $value): void
    {
        if ($attr === 'class') {
            self::mergeClasses($el, $value);
            return;
        }
        if ($attr === 'style') {
            self::mergeStyles($el, $value);
            return;
        }
        if ($value === null) {
            $el->removeAttribute($attr);
            return;
        }
        if (isset(self::BOOLEAN_ATTRIBUTES[strtolower($attr)])) {
            self::setBooleanAttribute($el, strtolower($attr), $value);
            return;
        }
        $el->setAttribute($attr, self::stringifyAttr($value));
    }

    /**
     * `class.bind` / `.class` merging: accepts string, list, or assoc map
     * (truthy values -> class names). Static classes already present are
     * preserved.
     */
    public static function mergeClasses(\Dom\Element $el, mixed $value): void
    {
        $toAdd = self::classesToAdd($value);
        if ($toAdd === []) {
            return;
        }
        $existing = $el->classList;
        foreach ($toAdd as $name) {
            if ($name !== '' && !$existing->contains($name)) {
                $existing->add($name);
            }
        }
    }

    /**
     * Toggle a specific class name by truthiness (`foo.class="cond"`).
     */
    public static function toggleClass(\Dom\Element $el, string $names, mixed $value): void
    {
        $truthy = Operators::truthy($value);
        foreach (self::splitClassString($names) as $name) {
            if ($truthy) {
                if (!$el->classList->contains($name)) {
                    $el->classList->add($name);
                }
            } else {
                $el->classList->remove($name);
            }
        }
    }

    /**
     * `prop.style="expr"` — set a single style property, `!important`
     * suffix and `--vars` supported, null removes.
     */
    public static function setStyleProperty(\Dom\Element $el, string $prop, mixed $value): void
    {
        $styles = self::styleMap($el);
        if ($value === null) {
            unset($styles[$prop]);
        } else {
            $styles[$prop] = self::stringifyAttr($value);
        }
        self::writeStyleMap($el, $styles);
    }

    /**
     * `style.bind` merging: string ("a: b; c: d") or map
     * (camelCase -> kebab-case).
     */
    public static function mergeStyles(\Dom\Element $el, mixed $value): void
    {
        $styles = self::styleMap($el);
        foreach (self::styleTuples($value) as [$name, $val]) {
            if ($val === '') {
                unset($styles[$name]);
            } else {
                $styles[$name] = $val;
            }
        }
        self::writeStyleMap($el, $styles);
    }

    /**
     * @return list<string>
     */
    public static function classesToAdd(mixed $value): array
    {
        if (is_string($value)) {
            return self::splitClassString($value);
        }
        if (!is_iterable($value) && !is_object($value)) {
            return [];
        }
        if (is_object($value) && !is_iterable($value)) {
            $value = get_object_vars($value);
        }
        $classes = [];
        /** @var iterable<array-key, mixed> $value */
        $isList = is_array($value) && array_is_list($value);
        foreach ($value as $key => $item) {
            if ($isList) {
                array_push($classes, ...self::classesToAdd($item));
            } else {
                // map: key is the class name, value is truthiness
                if (!empty($item) && is_string($key)) {
                    array_push($classes, ...self::splitClassString($key));
                }
            }
        }
        return $classes;
    }

    /**
     * @return list<string>
     */
    private static function splitClassString(string $classString): array
    {
        if (preg_match_all('/\S+/', $classString, $m) === 0) {
            return [];
        }
        return $m[0];
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function styleTuples(mixed $value): array
    {
        if (is_string($value)) {
            return self::styleTuplesFromString($value);
        }
        if (!is_iterable($value) && !is_object($value)) {
            return [];
        }
        $out = [];
        foreach (is_object($value) && !is_iterable($value) ? get_object_vars($value) : $value as $key => $val) {
            if (is_int($key) && (is_array($val) || is_object($val) || is_string($val) && str_contains((string) $val, ':'))) {
                array_push($out, ...self::styleTuples($val));
            } else {
                $out[] = [kebabCase((string) $key), self::stringifyAttr($val)];
            }
        }
        return $out;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private static function styleTuplesFromString(string $value): array
    {
        $tuples = [];
        $offset = 0;
        $currentChunk = '';
        $len = strlen($value);
        while ($offset < $len) {
            $nextSplit = strpos($value, ';', $offset);
            if ($nextSplit === false) {
                $nextSplit = $len;
            }
            $currentChunk .= substr($value, $offset, $nextSplit - $offset);
            $offset = $nextSplit + 1;
            // never split inside url(...)
            if (preg_match('/url\([^)]*$/', $currentChunk)) {
                $currentChunk .= ';';
                continue;
            }
            $indexOfColon = strpos($currentChunk, ':');
            if ($indexOfColon !== false) {
                $tuples[] = [
                    trim(substr($currentChunk, 0, $indexOfColon)),
                    trim(substr($currentChunk, $indexOfColon + 1)),
                ];
            }
            $currentChunk = '';
        }
        return $tuples;
    }

    /**
     * @return array<string, string>
     */
    private static function styleMap(\Dom\Element $el): array
    {
        $map = [];
        foreach (self::styleTuplesFromString((string) $el->getAttribute('style')) as [$name, $val]) {
            $map[$name] = $val;
        }
        return $map;
    }

    /**
     * @param array<string, string> $styles
     */
    private static function writeStyleMap(\Dom\Element $el, array $styles): void
    {
        $out = '';
        foreach ($styles as $name => $val) {
            $out .= $name . ': ' . $val . '; ';
        }
        if ($out === '') {
            $el->removeAttribute('style');
        } else {
            $el->setAttribute('style', rtrim($out));
        }
    }

    public static function stringifyAttr(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        return Operators::stringify($value);
    }
}
