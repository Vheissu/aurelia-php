<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Twig\Error\SyntaxError;

/**
 * Rewrites Aurelia component tags in a Twig source into plain Twig
 * before the stock lexer runs, keeping line numbers identical by
 * replacing consumed text with `{#...#}` whitespace comments.
 *
 *  - `<user-card :user="u" />` → `{{ au_element('user-card', {...}, {}) }}`
 *  - `<user-card>…</user-card>` → `{% set %}`/`{% endset %}` capture of
 *    the default slot, then the `au_element` call
 *  - `{% block name %}`/`{% endblock %}` inside a component body → named
 *    slot capture
 *  - `<au-slot name="x">…</au-slot>` → `{{ au_slot('x', fallback) }}`
 *  - `<au-viewport …/>` / `<au-compose …/>` → `viewport()`/`au_compose()`
 *
 * Aurelia `.html` binding syntax (`attr.bind`, `click.trigger`,
 * `${expr}`) is not rewritten; nested components nest because each
 * inner tag emits its own balanced capture.
 */
final class PreLexer
{
    private const string TAG_OPEN = '[a-z][a-z0-9]*(?:-[a-z0-9]+)+';
    private const string RAW_TEXT = 'script|style|textarea|title';

    private int $counter = 0;

    /** @var list<array{name: string, special: string, attrName: string, line: int, chunks: array<string, list<string>>, currentSlot: string, attrs?: list<array{0: string, 1: string|true}>}> */
    private array $stack = [];

    public static function rewrite(string $code): string
    {
        return (new self())->run($code);
    }

    private function run(string $code): string
    {
        $out = '';
        $i = 0;
        $n = strlen($code);

        while ($i < $n) {
            // Twig syntax — copy through its terminator unchanged.
            if (substr($code, $i, 2) === '{#') {
                $end = strpos($code, '#}', $i + 2);
                $out .= $end === false ? substr($code, $i) : substr($code, $i, $end + 2 - $i);
                $i = $end === false ? $n : $end + 2;
                continue;
            }
            if (substr($code, $i, 2) === '{{') {
                $end = $this->scanPrintTagEnd($code, $i + 2);
                $out .= $end === false ? substr($code, $i) : substr($code, $i, $end + 2 - $i);
                $i = $end === false ? $n : $end + 2;
                continue;
            }
            if (substr($code, $i, 2) === '{%') {
                $i = $this->consumeBlockTag($code, $i, $out);
                continue;
            }

            if (substr($code, $i, 4) === '<!--') {
                $end = strpos($code, '-->', $i + 4);
                $out .= $end === false ? substr($code, $i) : substr($code, $i, $end + 3 - $i);
                $i = $end === false ? $n : $end + 3;
                continue;
            }

            if ($code[$i] === '<') {
                // closing component tag
                if (preg_match('!\G</(' . self::TAG_OPEN . ')\s*>!', $code, $m, 0, $i)) {
                    $name = $m[1];
                    $top = end($this->stack);
                    if ($top !== false && $top['name'] === $name) {
                        $out .= $this->linePad(substr($code, $i, strlen($m[0])));
                        $out .= $this->closeTag();
                        $i += strlen($m[0]);
                        continue;
                    }
                    if ($top !== false) {
                        throw new SyntaxError(
                            sprintf('Closing tag </%s> does not match open component <%s> (line %d).', $name, $top['name'], $top['line']),
                            $this->lineOf($code, $i),
                        );
                    }
                    $out .= $m[0];
                    $i += strlen($m[0]);
                    continue;
                }
                // opening tag — component, special, or raw-text trigger
                if (preg_match('!\G<(' . self::TAG_OPEN . ')(?=[\s/>])!', $code, $m, 0, $i)) {
                    $i = $this->consumeStartTag($code, $i, $m[1], $out);
                    continue;
                }
                if (preg_match('!\G<(' . self::RAW_TEXT . ')(?=[\s/>])!i', $code, $m, 0, $i)) {
                    // raw text element — copy through its close tag
                    $len = $this->rawLength($code, $i, $m[1]);
                    $out .= substr($code, $i, $len);
                    $i += $len;
                    continue;
                }
            }

            $out .= $code[$i];
            $i++;
        }

        if ($this->stack !== []) {
            $top = end($this->stack);
            throw new SyntaxError(
                sprintf('Unclosed component tag <%s> opened at line %d.', $top['name'], $top['line']),
                $this->lineOf($code, $n),
            );
        }
        return $out;
    }

    /** Length from a raw-text open tag through its matching close tag. */
    private function rawLength(string $code, int $from, string $name): int
    {
        if (!preg_match('!</' . $name . '\s*>!i', $code, $m, PREG_OFFSET_CAPTURE, $from)) {
            return strlen($code) - $from;
        }
        return $m[0][1] + strlen($m[0][0]) - $from;
    }

    /** `{% ... %}` handling: verbatim, named-slot blocks, or plain copy. */
    private function consumeBlockTag(string $code, int $i, string &$out): int
    {
        if (!preg_match('/\G{%\s*-?\s*([a-z_]+)(.*?)%}/s', $code, $m, 0, $i)) {
            // not a full tag — copy up to %}
            $end = strpos($code, '%}', $i + 2);
            $out .= $end === false ? substr($code, $i) : substr($code, $i, $end + 2 - $i);
            return $end === false ? strlen($code) : $end + 2;
        }
        $tag = $m[1];
        $whole = $m[0];
        $after = $i + strlen($whole);

        if ($tag === 'verbatim') {
            if (!preg_match('/\{%-?\s*endverbatim\s*-?%\}/i', $code, $vm, PREG_OFFSET_CAPTURE, $after)) {
                $out .= substr($code, $i);
                return strlen($code);
            }
            $end = $vm[0][1] + strlen($vm[0][0]);
            $out .= substr($code, $i, $end - $i);
            return $end;
        }

        $top = end($this->stack);

        if ($tag === 'block' && $top !== false && preg_match('/^\s*([A-Za-z0-9_-]+)/', $m[2], $bm)) {
            // named slot inside a component body — capture into that
            // slot until the matching {% endblock %}
            $slot = strtolower($bm[1]);
            $out .= $this->linePad($whole);
            $out .= '{% endset %}{% set ' . ($var = $this->slotVar($slot)) . ' %}';
            $top['chunks'][$slot][] = $var;
            $top['currentSlot'] = $slot;
            $this->stack[count($this->stack) - 1] = $top;
            return $after;
        }

        if ($tag === 'endblock' && $top !== false && $top['currentSlot'] !== 'default') {
            $out .= $this->linePad($whole);
            $out .= '{% endset %}{% set ' . ($var = $this->slotVar('default')) . ' %}';
            $top['chunks']['default'][] = $var;
            $top['currentSlot'] = 'default';
            $this->stack[count($this->stack) - 1] = $top;
            return $after;
        }

        $out .= $whole;
        return $after;
    }

    private function slotVar(string $slot): string
    {
        $slug = preg_replace('/[^A-Za-z0-9_]/', '_', $slot);
        return '__au_slot_' . $slug . '_' . (++$this->counter);
    }

    /**
     * Consume `<name attrs>` / `<name attrs />`. Returns the new offset;
     * emits the rewrite into $out.
     */
    private function consumeStartTag(string $code, int $i, string $name, string &$out): int
    {
        $line = $this->lineOf($code, $i);
        $j = $i + strlen($name) + 1;
        $attrs = [];
        $selfClose = false;
        $n = strlen($code);

        // attribute scan
        while ($j < $n) {
            $c = $code[$j];
            if ($c === ' ' || $c === "\t" || $c === "\r" || $c === "\n") {
                $j++;
                continue;
            }
            if (substr($code, $j, 2) === '/>') {
                $selfClose = true;
                $j += 2;
                break;
            }
            if ($c === '>') {
                $j++;
                break;
            }
            $two = substr($code, $j, 2);
            if ($two === '{{' || $two === '{%' || $two === '{#') {
                throw new SyntaxError('Twig syntax is not allowed inside a component tag; close the tag first.', $this->lineOf($code, $j));
            }
            if (!preg_match('/\G(:?[A-Za-z_][A-Za-z0-9_.:-]*)/', $code, $am, 0, $j)) {
                throw new SyntaxError('Malformed attribute in component tag <' . $name . '>.', $this->lineOf($code, $j));
            }
            $attrName = $am[1];
            $j += strlen($attrName);
            $value = true; // bare attribute
            while ($j < $n && ($code[$j] === ' ' || $code[$j] === "\t" || $code[$j] === "\r" || $code[$j] === "\n")) {
                $j++;
            }
            if ($j < $n && $code[$j] === '=') {
                $j++;
                while ($j < $n && ($code[$j] === ' ' || $code[$j] === "\t")) {
                    $j++;
                }
                if ($j < $n && ($code[$j] === '"' || $code[$j] === "'")) {
                    $q = $code[$j];
                    $start = ++$j;
                    $end = strpos($code, $q, $j);
                    if ($end === false) {
                        throw new SyntaxError('Unterminated attribute value in <' . $name . '>.', $line);
                    }
                    $value = substr($code, $start, $end - $start);
                    $j = $end + 1;
                } else {
                    $start = $j;
                    while ($j < $n && !in_array($code[$j], [' ', "\t", "\r", "\n", '>', '/'], true)) {
                        $j++;
                    }
                    $value = substr($code, $start, $j - $start);
                }
            }
            $attrs[] = [$attrName, $value];
        }
        if ($j > $n || ($j === $n && !$selfClose && !str_ends_with(substr($code, $i, $j - $i), '>'))) {
            throw new SyntaxError('Unterminated component tag <' . $name . '>.', $line);
        }

        $tagText = substr($code, $i, $j - $i);
        $pad = $this->linePad($tagText);

        if ($name === 'au-slot') {
            $slotName = $this->auSlotName($attrs);
            if ($selfClose) {
                $out .= $pad . "{{ au_slot({$slotName}, '') }}";
                return $j;
            }
            $out .= $pad . '{% set ' . ($var = $this->slotVar('default')) . ' %}';
            $this->stack[] = ['name' => $name, 'special' => 'slot', 'attrName' => $slotName, 'line' => $line, 'chunks' => ['default' => [$var]], 'currentSlot' => 'default'];
            return $j;
        }

        if ($name === 'au-viewport' || $name === 'au-compose') {
            $call = $name === 'au-viewport' ? 'au_viewport' : 'au_compose';
            $out .= $pad . '{{ ' . $call . '(' . $this->attrsExpr($attrs) . ') }}';
            if (!$selfClose) {
                // these take no body — an explicit </name> close is
                // consumed; only whitespace may sit between the tags
                return $this->consumeEmptyClose($code, $j, $name, $out);
            }
            return $j;
        }

        if ($selfClose) {
            $out .= $pad . "{{ au_element('{$name}', " . $this->attrsExpr($attrs) . ', []) }}';
            return $j;
        }

        $out .= $pad . '{% set ' . ($var = $this->slotVar('default')) . ' %}';
        $this->stack[] = ['name' => $name, 'special' => 'element', 'attrName' => '', 'line' => $line, 'chunks' => ['default' => [$var]], 'currentSlot' => 'default', 'attrs' => $attrs];
        return $j;
    }

    /** Emit the closing rewrite for the innermost open frame. */
    private function closeTag(): string
    {
        $frame = array_pop($this->stack);
        if ($frame === null) {
            return '';
        }
        $slotsExpr = $this->slotsExpr($frame['chunks']);
        $emit = '{% endset %}';
        if ($frame['special'] === 'slot') {
            $emit .= '{{ au_slot(' . $frame['attrName'] . ', ' . $this->slotConcat($frame['chunks']['default'] ?? []) . ') }}';
        } else {
            $emit .= "{{ au_element('{$frame['name']}', " . $this->attrsExpr($frame['attrs'] ?? []) . ', ' . $slotsExpr . ') }}';
        }
        return $emit;
    }

    /** @param array<string, list<string>> $chunks */
    private function slotsExpr(array $chunks): string
    {
        if ($chunks === []) {
            return '[]';
        }
        $parts = [];
        foreach ($chunks as $name => $vars) {
            $parts[] = "'" . $name . "': " . $this->slotConcat($vars);
        }
        return '{' . implode(', ', $parts) . '}';
    }

    /** @param list<string> $vars */
    private function slotConcat(array $vars): string
    {
        if ($vars === []) {
            return "''";
        }
        return implode(' ~ ', $vars);
    }

    /** @param list<array{0: string, 1: string|true}> $attrs */
    private function attrsExpr(array $attrs): string
    {
        if ($attrs === []) {
            return '[]';
        }
        $parts = [];
        foreach ($attrs as [$attrName, $value]) {
            $parts[] = "'" . str_replace("'", "\\'", $attrName) . "': " . $this->valueExpr($attrName, $value);
        }
        return '{' . implode(', ', $parts) . '}';
    }

    private function valueExpr(string $attrName, string|true $value): string
    {
        if ($value === true) {
            return 'true';
        }
        if (str_starts_with($attrName, ':')) {
            return '(' . $value . ')';
        }
        // interpolate {{ }} inside literal values
        $parts = [];
        $rest = $value;
        while (preg_match('/\{\{(.*?)\}\}/s', $rest, $m, PREG_OFFSET_CAPTURE)) {
            $lit = substr($rest, 0, $m[0][1]);
            if ($lit !== '') {
                $parts[] = $this->lit($lit);
            }
            $parts[] = '(' . $m[1][0] . ')';
            $rest = substr($rest, $m[0][1] + strlen($m[0][0]));
        }
        if ($rest !== '' || $parts === []) {
            $parts[] = $this->lit($rest);
        }
        return implode(' ~ ', $parts);
    }

    private function lit(string $s): string
    {
        return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $s) . "'";
    }

    /**
     * End offset of a `{{ ... }}` print tag: skips single- and
     * double-quoted strings (backslash escapes honoured) and tracks
     * `{`/`}` depth so nested hashes like `{{ {a: {b: 1}} }}` and
     * strings containing `}}` do not end the tag early.
     */
    private function scanPrintTagEnd(string $code, int $from): int|false
    {
        $n = strlen($code);
        $depth = 0;
        for ($i = $from; $i < $n; $i++) {
            $c = $code[$i];
            if ($c === "'" || $c === '"') {
                $q = $c;
                for ($i++; $i < $n; $i++) {
                    if ($code[$i] === '\\') {
                        $i++;
                        continue;
                    }
                    if ($code[$i] === $q) {
                        break;
                    }
                }
                continue;
            }
            if ($c === '{') {
                $depth++;
                continue;
            }
            if ($c === '}') {
                if ($depth === 0 && $i + 1 < $n && $code[$i + 1] === '}') {
                    return $i;
                }
                if ($depth > 0) {
                    $depth--;
                }
            }
        }
        return false;
    }

    /** @param list<array{0: string, 1: string|true}> $attrs */
    private function auSlotName(array $attrs): string
    {
        foreach ($attrs as [$attrName, $value]) {
            if ($attrName === 'name' && is_string($value)) {
                return "'" . str_replace("'", "\\'", $value) . "'";
            }
            if ($attrName === ':name' && is_string($value)) {
                return '(' . $value . ')';
            }
        }
        return "'default'";
    }

    /**
     * After a non-self-closing <au-viewport>/<au-compose>: consume the
     * matching close tag when it immediately follows. Whitespace between
     * the tags is fine; non-whitespace content is a syntax error at its
     * line. When no close tag exists — or another `<name` opens first,
     * in which case this tag stands alone and the close belongs to the
     * inner one — the offset is returned unchanged.
     */
    private function consumeEmptyClose(string $code, int $j, string $name, string &$out): int
    {
        if (!preg_match('!<(/?)' . preg_quote($name, '!') . '(?=[\s/>])!', $code, $m, PREG_OFFSET_CAPTURE, $j)) {
            return $j;
        }
        if ($m[1][0] === '') {
            // another opening <name comes first — its close tag is its
            // own, not ours
            return $j;
        }
        if (!preg_match('!\G</' . preg_quote($name, '!') . '\s*>!', $code, $cm, 0, $m[0][1])) {
            // `</name` without a clean `>` — not a valid close tag;
            // leave it as literal output and stand alone
            return $j;
        }
        $between = substr($code, $j, $m[0][1] - $j);
        if (trim($between) !== '') {
            throw new SyntaxError(
                sprintf('<%s> takes no content.', $name),
                $this->lineOf($code, $j + (strlen($between) - strlen(ltrim($between)))),
            );
        }
        $end = $m[0][1] + strlen($cm[0]);
        $out .= $this->linePad(substr($code, $j, $end - $j));
        return $end;
    }

    /** Replace newlines in consumed source with a same-line-count comment. */
    private function linePad(string $consumed): string
    {
        $nl = substr_count($consumed, "\n");
        if ($nl === 0) {
            return '';
        }
        return '{#' . str_repeat("\n", $nl) . '#}';
    }

    private function lineOf(string $code, int $offset): int
    {
        return substr_count($code, "\n", 0, $offset) + 1;
    }
}
