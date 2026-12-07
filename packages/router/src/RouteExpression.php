<?php

declare(strict_types=1);

namespace Aurelia\Router;

/**
 * Port of packages/router/src/route-expression.ts — the URL path grammar
 * producing viewport instructions.
 *
 * Grammar (precedence low→high): CompositeSegment (`+` siblings) >
 * ScopedSegment (`/` hierarchy) > SegmentGroup (`(…)`) > Segment
 * (`component@viewport!`) > Component + optional `(k=v,…)` parameter
 * list.
 */

/** @internal */
final class ExprParserState
{
    private const TERMINAL = ['?', '#', '/', '+', '(', ')', '@', '!', '=', ',', '&', "'", '~', ';'];

    private string $rest;
    /** @var array<int, string> */
    private array $buffers = [];
    private int $bufferIndex = 0;
    private int $index = 0;

    public function __construct(
        private readonly string $input,
    ) {
        $this->rest = $input;
    }

    public function done(): bool
    {
        return $this->rest === '';
    }

    public function startsWith(string ...$values): bool
    {
        foreach ($values as $value) {
            if (str_starts_with($this->rest, $value)) {
                return true;
            }
        }
        return false;
    }

    public function startsWithTerminal(): bool
    {
        return $this->startsWith(...self::TERMINAL);
    }

    public function consumeOptional(string $str): bool
    {
        if ($this->startsWith($str)) {
            $this->rest = substr($this->rest, strlen($str));
            $this->index += strlen($str);
            $this->append($str);
            return true;
        }
        return false;
    }

    public function consume(string $str): void
    {
        if (!$this->consumeOptional($str)) {
            $this->expect("'{$str}'");
        }
    }

    public function expect(string $msg): never
    {
        throw new RouterException("Invalid route expression: expected {$msg} at index {$this->index} in '{$this->input}' (rest: '{$this->rest}')");
    }

    public function ensureDone(): void
    {
        if (!$this->done()) {
            throw new RouterException("Invalid route expression: '{$this->input}' was not fully consumed; stopped at index {$this->index} (rest: '{$this->rest}')");
        }
    }

    public function advance(): void
    {
        $char = $this->rest[0];
        $this->rest = substr($this->rest, 1);
        ++$this->index;
        $this->append($char);
    }

    public function record(): void
    {
        $this->buffers[$this->bufferIndex++] = '';
    }

    public function playback(): string
    {
        $bufferIndex = --$this->bufferIndex;
        $buffer = $this->buffers[$bufferIndex];
        $this->buffers[$bufferIndex] = '';
        return $buffer;
    }

    public function discard(): void
    {
        $this->buffers[--$this->bufferIndex] = '';
    }

    private function append(string $str): void
    {
        for ($i = 0; $i < $this->bufferIndex; ++$i) {
            $this->buffers[$i] .= $str;
        }
    }
}

/**
 * A parsed route expression; `toInstructions()` produces the top-level
 * viewport instructions.
 */
final class RouteExpression
{
    /**
     * @var array<string, array{0: bool, 1: CompositeSegmentExpression|ScopedSegmentExpression|SegmentGroupExpression|SegmentExpression}>
     */
    private static array $pathCache = [];

    /**
     * @param array<int|string, string|list<string>> $queryParams
     */
    public function __construct(
        public readonly bool $isAbsolute,
        public readonly CompositeSegmentExpression|ScopedSegmentExpression|SegmentGroupExpression|SegmentExpression $root,
        public readonly array $queryParams,
        public readonly ?string $fragment,
    ) {
    }

    /**
     * @param array<int|string, string|list<string>> $queryParams
     */
    public static function parse(string $path, array $queryParams = [], ?string $fragment = null): self
    {
        if ($path === '') {
            return new self(false, SegmentExpression::empty(), $queryParams, $fragment);
        }

        // only the path AST is cached (bounded) — params/fragment
        // attach per call so the cache cannot grow unboundedly
        $parsed = self::$pathCache[$path] ?? null;
        if ($parsed === null) {
            if (count(self::$pathCache) >= 512) {
                self::$pathCache = [];
            }
            $parsed = self::$pathCache[$path] = self::doParse($path);
        }
        return new self($parsed[0], $parsed[1], $queryParams, $fragment);
    }

    /**
     * @return array{0: bool, 1: CompositeSegmentExpression|ScopedSegmentExpression|SegmentGroupExpression|SegmentExpression}
     */
    private static function doParse(string $path): array
    {
        $state = new ExprParserState($path);
        $state->record();
        $isAbsolute = $state->consumeOptional('/');
        $root = CompositeSegmentExpression::parse($state);
        $state->ensureDone();
        $state->discard();

        return [$isAbsolute, $root];
    }

    /**
     * @return list<ViewportInstruction>
     */
    public function toInstructions(): array
    {
        return $this->root->toInstructions(0, 0);
    }
}

/**
 * One or more sibling segments separated by `+`.
 */
final class CompositeSegmentExpression
{
    /**
     * @param list<ScopedSegmentExpression|SegmentGroupExpression|SegmentExpression> $siblings
     */
    public function __construct(
        public readonly array $siblings,
    ) {
    }

    /** @internal */
    public static function parse(ExprParserState $state): self|ScopedSegmentExpression|SegmentGroupExpression|SegmentExpression
    {
        $state->record();

        $append = $state->consumeOptional('+');
        $siblings = [];
        do {
            $siblings[] = ScopedSegmentExpression::parse($state);
        } while ($state->consumeOptional('+'));

        if (!$append && count($siblings) === 1) {
            $state->discard();
            return $siblings[0];
        }

        $state->discard();
        return new self($siblings);
    }

    /**
     * @return list<ViewportInstruction>
     */
    public function toInstructions(int $open, int $close): array
    {
        $count = count($this->siblings);
        switch ($count) {
            case 0:
                return [];
            case 1:
                return $this->siblings[0]->toInstructions($open, $close);
            case 2:
                return [
                    ...$this->siblings[0]->toInstructions($open, 0),
                    ...$this->siblings[1]->toInstructions(0, $close),
                ];
            default:
                $out = $this->siblings[0]->toInstructions($open, 0);
                for ($i = 1; $i < $count - 1; ++$i) {
                    array_push($out, ...$this->siblings[$i]->toInstructions(0, 0));
                }
                array_push($out, ...$this->siblings[$count - 1]->toInstructions(0, $close));
                return $out;
        }
    }
}

/**
 * `left/right` — a slash-separated scoped segment.
 */
final class ScopedSegmentExpression
{
    public function __construct(
        public readonly SegmentGroupExpression|SegmentExpression $left,
        public readonly ScopedSegmentExpression|SegmentGroupExpression|SegmentExpression $right,
    ) {
    }

    /** @internal */
    public static function parse(ExprParserState $state): self|SegmentGroupExpression|SegmentExpression
    {
        $state->record();

        $left = SegmentGroupExpression::parse($state);

        if ($state->consumeOptional('/')) {
            $right = self::parse($state);
            $state->discard();
            return new self($left, $right);
        }

        $state->discard();
        return $left;
    }

    /**
     * @return list<ViewportInstruction>
     */
    public function toInstructions(int $open, int $close): array
    {
        $leftInstructions = $this->left->toInstructions($open, 0);
        $rightInstructions = $this->right->toInstructions(0, $close);
        $cur = $leftInstructions[count($leftInstructions) - 1];
        while ($cur->children !== []) {
            $cur = $cur->children[count($cur->children) - 1];
        }
        array_push($cur->children, ...$rightInstructions);
        return $leftInstructions;
    }
}

/**
 * A segment wrapped in `(...)`, increasing precedence.
 */
final class SegmentGroupExpression
{
    public function __construct(
        public readonly CompositeSegmentExpression|ScopedSegmentExpression|SegmentGroupExpression|SegmentExpression $expression,
    ) {
    }

    /** @internal */
    public static function parse(ExprParserState $state): self|SegmentExpression
    {
        $state->record();

        if ($state->consumeOptional('(')) {
            $expression = CompositeSegmentExpression::parse($state);
            $state->consume(')');
            $state->discard();
            return new self($expression);
        }

        $state->discard();
        return SegmentExpression::parse($state);
    }

    /**
     * @return list<ViewportInstruction>
     */
    public function toInstructions(int $open, int $close): array
    {
        return $this->expression->toInstructions($open + 1, $close + 1);
    }
}

/**
 * `component@viewport!` — a single non-composite segment.
 */
final class SegmentExpression
{
    public function __construct(
        public readonly ComponentExpression $component,
        public readonly ViewportExpression $viewport,
        public readonly bool $scoped,
    ) {
    }

    public static function empty(): self
    {
        return new self(ComponentExpression::empty(), ViewportExpression::empty(), true);
    }

    /** @internal */
    public static function parse(ExprParserState $state): self
    {
        $state->record();

        $component = ComponentExpression::parse($state);
        $viewport = ViewportExpression::parse($state);
        $scoped = !$state->consumeOptional('!');

        $state->discard();
        return new self($component, $viewport, $scoped);
    }

    /**
     * @return list<ViewportInstruction>
     */
    public function toInstructions(int $open, int $close): array
    {
        return [
            ViewportInstruction::create([
                'open' => $open,
                'close' => $close,
                'component' => $this->component->name,
                'params' => $this->component->parameterList->toObject(),
                'viewport' => $this->viewport->name,
            ]),
        ];
    }
}

/**
 * A component name — possibly dynamic (`:param` / `*star`).
 */
final class ComponentExpression
{
    public readonly bool $isParameter;
    public readonly bool $isStar;
    public readonly bool $isDynamic;
    public readonly string $parameterName;

    public function __construct(
        public readonly string $name,
        public readonly ParameterListExpression $parameterList,
    ) {
        $first = $name === '' ? '' : $name[0];
        switch ($first) {
            case ':':
                $this->isParameter = true;
                $this->isStar = false;
                $this->isDynamic = true;
                $this->parameterName = substr($name, 1);
                break;
            case '*':
                $this->isParameter = false;
                $this->isStar = true;
                $this->isDynamic = true;
                $this->parameterName = substr($name, 1);
                break;
            default:
                $this->isParameter = false;
                $this->isStar = false;
                $this->isDynamic = false;
                $this->parameterName = $name;
                break;
        }
    }

    public static function empty(): self
    {
        return new self('', ParameterListExpression::empty());
    }

    /** @internal */
    public static function parse(ExprParserState $state): self
    {
        $state->record();
        $state->record();
        if (!$state->done()) {
            if ($state->startsWith('./')) {
                $state->advance();
            } elseif ($state->startsWith('../')) {
                $state->advance();
                $state->advance();
            } else {
                while (!$state->done() && !$state->startsWithTerminal()) {
                    $state->advance();
                }
            }
        }

        $name = $state->playback();
        if ($name === '') {
            $state->expect('component name');
        }
        $parameterList = ParameterListExpression::parse($state);

        $state->discard();
        return new self($name, $parameterList);
    }
}

final class ViewportExpression
{
    public function __construct(
        public readonly ?string $name,
    ) {
    }

    public static function empty(): self
    {
        return new self('');
    }

    /** @internal */
    public static function parse(ExprParserState $state): self
    {
        $state->record();
        $name = null;

        if ($state->consumeOptional('@')) {
            $state->record();
            while (!$state->done() && !$state->startsWithTerminal()) {
                $state->advance();
            }

            $name = rawurldecode($state->playback());
            if ($name === '') {
                $state->expect('viewport name');
            }
        }

        $state->discard();
        return new self($name);
    }
}

final class ParameterListExpression
{
    /**
     * @param list<ParameterExpression> $expressions
     */
    public function __construct(
        public readonly array $expressions,
    ) {
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /** @internal */
    public static function parse(ExprParserState $state): self
    {
        $state->record();
        $expressions = [];
        if ($state->consumeOptional('(')) {
            do {
                $expressions[] = ParameterExpression::parse($state, count($expressions));
                if (!$state->consumeOptional(',')) {
                    break;
                }
            } while (!$state->done() && !$state->startsWith(')'));
            $state->consume(')');
        }

        $state->discard();
        return new self($expressions);
    }

    /**
     * @return array<string, string>
     */
    public function toObject(): array
    {
        $params = [];
        foreach ($this->expressions as $expr) {
            $params[$expr->key] = $expr->value;
        }
        return $params;
    }
}

final class ParameterExpression
{
    public function __construct(
        public readonly string $key,
        public readonly string $value,
    ) {
    }

    /** @internal */
    public static function parse(ExprParserState $state, int $index): self
    {
        $state->record();
        $state->record();
        while (!$state->done() && !$state->startsWithTerminal()) {
            $state->advance();
        }

        $key = $state->playback();
        if ($key === '') {
            $state->expect('parameter key');
        }

        if ($state->consumeOptional('=')) {
            $state->record();
            while (!$state->done() && !$state->startsWithTerminal()) {
                $state->advance();
            }
            $value = rawurldecode($state->playback());
            if ($value === '') {
                $state->expect('parameter value');
            }
        } else {
            $value = $key;
            $key = (string) $index;
        }

        $state->discard();
        return new self($key, $value);
    }
}
