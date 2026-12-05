<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Linear-scan attribute pattern matcher, ported from aurelia-core
 * attribute-pattern.ts. Patterns compile to token sequences
 * ('PART.PART' -> [PART, LIT('.'), PART]); the best match wins on
 * (statics, dynamics, symbols) score.
 * @internal
 */
final class SyntaxInterpreter
{
    public const int TOKEN_PART = 0;
    public const int TOKEN_LIT = 1;

    /** @var list<CompiledPattern> */
    private array $patterns = [];

    /** @var array<string, array{0: ?string, 1: list<string>}> */
    private array $cache = [];

    /**
     * @param list<AttributePatternDefinition> $defs
     */
    public function add(array $defs): void
    {
        foreach ($defs as $def) {
            $this->patterns[] = new CompiledPattern($def);
        }
    }

    /**
     * @return array{0: ?string, 1: list<string>} [pattern|null, parts]
     */
    public function interpret(string $name): array
    {
        if (array_key_exists($name, $this->cache)) {
            return $this->cache[$name];
        }

        /** @var ?CompiledPattern $bestPattern */
        $bestPattern = null;
        /** @var ?list<string> $bestParts */
        $bestParts = null;

        foreach ($this->patterns as $pattern) {
            $parts = $pattern->tryMatch($name);
            if ($parts === null) {
                continue;
            }
            if ($bestPattern === null || self::isBetterScore($pattern->score, $bestPattern->score)) {
                $bestPattern = $pattern;
                $bestParts = $parts;
            }
        }

        if ($bestPattern === null) {
            return $this->cache[$name] = [null, []];
        }
        return $this->cache[$name] = [$bestPattern->definition->pattern, $bestParts ?? []];
    }

    /**
     * @param array{statics: int, dynamics: int, symbols: int} $a
     * @param array{statics: int, dynamics: int, symbols: int} $b
     */
    private static function isBetterScore(array $a, array $b): bool
    {
        if ($a['statics'] !== $b['statics']) {
            return $a['statics'] > $b['statics'];
        }
        if ($a['dynamics'] !== $b['dynamics']) {
            return $a['dynamics'] > $b['dynamics'];
        }
        return $a['symbols'] > $b['symbols'];
    }
}

/** @internal */
final class CompiledPattern
{
    /** @var list<array{0: int, 1: string}> */
    public readonly array $tokens;
    /** @var array{statics: int, dynamics: int, symbols: int} */
    public readonly array $score;
    /** @var array<string, true> */
    public readonly array $symbolSet;

    public function __construct(
        public readonly AttributePatternDefinition $definition,
    ) {
        $this->symbolSet = self::createSymbolSet($definition->symbols);
        [$this->tokens, $this->score] = self::compile($definition->pattern, $this->symbolSet);
    }

    /**
     * @return array<string, true>
     */
    private static function createSymbolSet(string $symbols): array
    {
        $set = [];
        $len = strlen($symbols);
        for ($i = 0; $i < $len; $i++) {
            $set[$symbols[$i]] = true;
        }
        return $set;
    }

    /**
     * @param array<string, true> $symbolSet
     * @return array{0: list<array{0: int, 1: string}>, 1: array{statics: int, dynamics: int, symbols: int}}
     */
    private static function compile(string $pattern, array $symbolSet): array
    {
        $tokens = [];
        $statics = 0;
        $dynamics = 0;
        $symbolCount = 0;
        $len = strlen($pattern);

        $i = 0;
        while ($i < $len) {
            if (substr($pattern, $i, 4) === 'PART') {
                $tokens[] = [SyntaxInterpreter::TOKEN_PART, ''];
                $dynamics++;
                $i += 4;
                continue;
            }

            $runStart = $i;
            while ($i < $len && substr($pattern, $i, 4) !== 'PART') {
                $i++;
            }
            $run = substr($pattern, $runStart, $i - $runStart);
            $runLen = strlen($run);

            $j = 0;
            while ($j < $runLen) {
                $isSymbol = isset($symbolSet[$run[$j]]);
                $k = $j + 1;
                while ($k < $runLen && isset($symbolSet[$run[$k]]) === $isSymbol) {
                    $k++;
                }
                $tokens[] = [SyntaxInterpreter::TOKEN_LIT, substr($run, $j, $k - $j)];
                if ($isSymbol) {
                    $symbolCount++;
                } else {
                    $statics++;
                }
                $j = $k;
            }
        }

        return [$tokens, ['statics' => $statics, 'dynamics' => $dynamics, 'symbols' => $symbolCount]];
    }

    /**
     * Match input; return extracted parts (non-symbol segments) or null.
     * @return list<string>|null
     */
    public function tryMatch(string $input): ?array
    {
        $parts = [];
        $symbolSet = $this->symbolSet;
        $pos = 0;
        $len = strlen($input);
        $currentPart = '';

        foreach ($this->tokens as [$kind, $value]) {
            if ($kind === SyntaxInterpreter::TOKEN_LIT) {
                if (substr($input, $pos, strlen($value)) !== $value) {
                    return null;
                }
                $vLen = strlen($value);
                for ($i = 0; $i < $vLen; $i++) {
                    $ch = $value[$i];
                    if (isset($symbolSet[$ch])) {
                        if ($currentPart !== '') {
                            $parts[] = $currentPart;
                            $currentPart = '';
                        }
                    } else {
                        $currentPart .= $ch;
                    }
                }
                $pos += $vLen;
            } else {
                $start = $pos;
                while ($pos < $len && !isset($symbolSet[$input[$pos]])) {
                    $pos++;
                }
                if ($pos === $start) {
                    return null;
                }
                $currentPart .= substr($input, $start, $pos - $start);
            }
        }

        if ($currentPart !== '') {
            $parts[] = $currentPart;
        }
        return $pos === $len ? $parts : null;
    }
}
