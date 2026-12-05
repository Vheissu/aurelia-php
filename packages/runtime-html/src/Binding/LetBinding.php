<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;

/**
 * `<let x.bind>` — writes the evaluated value into the scope's override
 * context (or binding context with `to-binding-context`).
 */
final class LetBinding extends Binding
{
    public function __construct(
        \Aurelia\RuntimeHtml\Controller $ownerController,
        \Aurelia\Kernel\Container $container,
        \Aurelia\ExpressionParser\Ast\Expression|string|null $sourceExpression,
        string $targetProperty,
        public readonly bool $toBindingContext,
    ) {
        parent::__construct($ownerController, $container, $sourceExpression, null, $targetProperty, \Aurelia\TemplateCompiler\BindingMode::toView);
    }

    public function bind(Scope $scope): void
    {
        if ($this->isBound) {
            return;
        }
        $this->isBound = true;
        $this->scope = $scope;
        $this->ensureParsed();
        /** @var \Aurelia\ExpressionParser\Ast\Expression $expr */
        $expr = $this->sourceExpression;
        $value = Ast::evaluate($expr, $scope, $this, null);
        Ast::bind($expr, $scope, $this);
        if ($this->toBindingContext) {
            $ctx = &$scope->bindingContext;
            if (is_array($ctx)) {
                $ctx[$this->targetProperty] = $value;
            } else {
                $ctx->{$this->targetProperty} = $value;
            }
        } else {
            $scope->overrideContext[$this->targetProperty] = $value;
        }
    }

    protected function updateTarget(mixed $value): void
    {
    }
}
