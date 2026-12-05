<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Binding;

use Aurelia\RuntimeHtml\Dom\DomWriter;

/**
 * `x.bind`/`one-time`/`to-view`/`from-view`/`two-way` bindings against DOM
 * elements or component bindables.
 */
final class PropertyBinding extends Binding
{
    /**
     * Set by the `attr` binding behavior: forces attribute-mode writing.
     */
    public bool $attrTarget = false;

    protected function applyValue(\Aurelia\Runtime\Scope $scope): void
    {
        // a from-view binding on a view-model bindable never writes
        // source -> target: the child's own value is authoritative and
        // propagates out via writeBack() at `bound`
        if ($this->mode === \Aurelia\TemplateCompiler\BindingMode::fromView
            && !$this->target instanceof \Dom\Node) {
            return;
        }
        parent::applyValue($scope);
    }

    protected function updateTarget(mixed $value): void
    {
        $target = $this->target;
        if ($target instanceof \Dom\Node) {
            DomWriter::setValue($this->ownerController, $target, $this->targetProperty, $value, $this->attrTarget);
            return;
        }
        // bindable (or plain) property write on a component view model
        $bindable = $this->ownerController->targetBindable($target, $this->targetProperty);
        if ($bindable !== null) {
            $value = $bindable->coerce($value);
        }
        if (is_object($target)) {
            if (!$target instanceof \stdClass
                && !property_exists($target, $this->targetProperty)
                && !method_exists($target, '__set')
                && (new \ReflectionClass($target))->getAttributes(\AllowDynamicProperties::class) === []
            ) {
                throw \Aurelia\RuntimeHtml\RuntimeHtmlException::create(
                    \Aurelia\RuntimeHtml\RuntimeHtmlError::UnknownBindableTarget,
                    $this->targetProperty,
                    $target::class,
                );
            }
            $target->{$this->targetProperty} = $value;
        } elseif (is_array($target)) {
            $this->target[$this->targetProperty] = $value;
        }
    }

    /**
     * Write the current target value back into the source expression's
     * scope (from-view/two-way propagation at child `bound`).
     */
    public function writeBack(\Aurelia\Runtime\Scope $scope): void
    {
        $target = $this->target;
        $value = is_object($target) ? ($target->{$this->targetProperty} ?? null) : null;
        $this->assign($scope, $value);
    }
}
