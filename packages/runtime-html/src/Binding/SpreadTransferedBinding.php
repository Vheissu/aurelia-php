<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\Runtime\Scope;

/**
 * `...$attrs` — applies the captured attribute instructions of the
 * enclosing custom element to the target element. The instructions are
 * pre-compiled at CE hydration and replayed here.
 */
final class SpreadTransferedBinding extends Binding
{
    /**
     * @param list<\Aurelia\TemplateCompiler\Instruction\Instruction> $instructions
     */
    public function __construct(
        \Aurelia\RuntimeHtml\Controller $ownerController,
        \Aurelia\Kernel\Container $container,
        \Dom\Node $target,
        public readonly array $instructions,
    ) {
        parent::__construct($ownerController, $container, '', $target, '', \Aurelia\TemplateCompiler\BindingMode::toView);
    }

    public function bind(Scope $scope): void
    {
        if ($this->isBound) {
            return;
        }
        $this->isBound = true;
        $this->scope = $scope;
    }

    protected function updateTarget(mixed $value): void
    {
    }
}
