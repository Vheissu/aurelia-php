<?php

declare(strict_types=1);

namespace Aurelia\Router;

use Aurelia\RouteRecognizer\RecognizedRoute;

/**
 * A single routing instruction: a component path/name with parameters,
 * an optional target viewport and child instructions.
 *
 * Port of TS `ViewportInstruction` limited to the string-component form
 * used by server-side resolution (class-typed components are represented
 * via `component` holding the class-string and resolved lazily).
 */
final class ViewportInstruction
{
    /**
     * @param mixed $component The raw path string, route id, class-string,
     *        element name, ElementComponentDefinition or RouteConfig.
     * @param array<int|string, string>|null $params
     * @param list<ViewportInstruction> $children
     */
    public function __construct(
        public int $open,
        public int $close,
        public ?MatchedRoute $recognizedRoute,
        public mixed $component,
        public ?string $viewport,
        public ?array $params,
        public array $children,
    ) {
    }

    /**
     * @param array<string,mixed>|string|ViewportInstruction $instruction
     */
    public static function create(array|string|ViewportInstruction $instruction): self
    {
        if ($instruction instanceof self) {
            return $instruction;
        }
        if (is_string($instruction)) {
            return new self(0, 0, null, $instruction, null, null, []);
        }
        $children = [];
        foreach (($instruction['children'] ?? []) as $child) {
            $children[] = self::create($child);
        }
        return new self(
            $instruction['open'] ?? 0,
            $instruction['close'] ?? 0,
            $instruction['recognizedRoute'] ?? null,
            $instruction['component'] ?? '',
            $instruction['viewport'] ?? null,
            isset($instruction['params']) && is_array($instruction['params']) ? $instruction['params'] : null,
            $children,
        );
    }

    public function cloneInstruction(): self
    {
        return new self(
            $this->open,
            $this->close,
            $this->recognizedRoute,
            $this->component,
            $this->viewport,
            $this->params,
            [...$this->children],
        );
    }

    /**
     * Structural containment used for `isActive` checks (TS `contains`).
     */
    public function contains(self $other): bool
    {
        if (count($this->children) < count($other->children)) {
            return false;
        }
        if ($this->component !== $other->component) {
            return false;
        }
        $vp = $this->viewport;
        $otherVp = $other->viewport;
        if ($vp !== null && $otherVp !== null && $vp !== $otherVp) {
            return false;
        }
        foreach ($other->children as $i => $child) {
            if (!$this->children[$i]->contains($child)) {
                return false;
            }
        }
        return true;
    }

    public function toUrlComponent(bool $recursive = true): string
    {
        $component = $this->recognizedRoute?->route->path
            ?? (is_string($this->component) ? $this->component : '');
        $vp = $this->viewport;
        $viewport = $component === '' || $vp === null || $vp === '' || $vp === RouteConfig::DEFAULT_VIEWPORT
            ? ''
            : "@{$vp}";
        $thisPart = str_repeat('(', $this->open) . $component . self::stringifyParams($this->params) . $viewport . str_repeat(')', $this->close);
        $childPart = $recursive ? implode('+', array_map(fn ($c) => $c->toUrlComponent(), $this->children)) : '';
        return $thisPart !== ''
            ? ($childPart !== '' ? "{$thisPart}/{$childPart}" : $thisPart)
            : $childPart;
    }

    /**
     * @param array<int|string, string>|null $params
     */
    private static function stringifyParams(?array $params): string
    {
        if ($params === null || $params === []) {
            return '';
        }
        $parts = [];
        foreach ($params as $k => $v) {
            $parts[] = is_int($k) ? (string) $v : "{$k}={$v}";
        }
        return '(' . implode(',', $parts) . ')';
    }
}
