<?php

declare(strict_types=1);

namespace Aurelia\TemplateCompiler;

/**
 * Maps attribute names to DOM property names per element tag, and decides
 * which attribute/property pairs default to two-way binding for `.bind`.
 * Implementation lives in runtime-html (it is DOM aware).
 */
interface AttrMapperInterface
{
    /**
     * Allow applications to teach Aurelia how to map attributes to
     * properties based on element tag name.
     *
     * @param array<string, array<string, string>> $config tagName => attr => prop
     */
    public function useMapping(array $config): void;

    /**
     * @param array<string, string> $config attr => prop for all elements
     */
    public function useGlobalMapping(array $config): void;

    /**
     * @param callable(\Dom\Element, string): bool $fn
     */
    public function useTwoWay(callable $fn): void;

    public function isTwoWay(\Dom\Element $node, string $attrName): bool;

    /**
     * Returns the property name for an attribute on an element, or null
     * when there is no explicit mapping.
     */
    public function map(\Dom\Element $node, string $attr): ?string;
}
