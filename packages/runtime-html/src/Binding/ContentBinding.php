<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\Runtime\Operators;
use Aurelia\Runtime\Scope;

/**
 * A single `${expr}` inside text content: writes the evaluated value into
 * a text node.
 */
final class ContentBinding extends Binding
{
    protected function applyValue(Scope $scope): void
    {
        $this->ensureParsed();
        Operators::withSource(
            $this->expressionSourceText(),
            function () use ($scope): void {
                $value = $this->evaluate($scope);
                foreach ($this->postProcessors as $processor) {
                    $value = $processor($value);
                }
                $this->updateTarget(Operators::stringify($value));
            });
    }

    protected function updateTarget(mixed $value): void
    {
        $target = $this->target;
        if ($target instanceof \Dom\Text || $target instanceof \Dom\CharacterData) {
            $target->data = (string) $value;
        }
    }
}
