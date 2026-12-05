<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;

use Aurelia\ExpressionParser\Ast\BindingBehaviorExpression;
use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\Kernel\DI;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\CustomAttribute;
use Aurelia\RuntimeHtml\HydrationContext;
use Aurelia\TemplateCompiler\BindingMode;

/**
 * `<div validation-errors.from-view="errs">` — during `binding`, scans
 * the host's descendant `& validate` instructions (compile-time rows,
 * before the flush), evaluates their object/property in the enclosing
 * scope, and exposes matching failed results through `errors`.
 *
 * Bindings nested inside template controllers under the host belong to
 * other views and are not scanned (documented limitation).
 */
#[CustomAttribute(name: 'validation-errors', bindables: ['controller', 'errors'], defaultProperty: 'errors')]
final class ValidationErrorsCustomAttribute
{
    public ?ValidationController $controller = null;

    /** @var list<ValidationResultTarget> */
    public array $errors = [];

    public function __construct(
        private readonly ?HydrationContext $hydrationContext = null,
    ) {
    }

    public function binding(): void
    {
        $hc = $this->hydrationContext;
        if ($this->controller === null) {
            $container = $hc?->controller?->container;
            if ($container !== null) {
                /** @var ValidationController|null $controller */
                $controller = $container->get(DI::optional(ValidationController::class));
                $this->controller = $controller;
            }
        }
        $controller = $this->controller;
        $scope = $hc?->controller?->scope;
        if ($controller === null || $hc === null || !$scope instanceof Scope) {
            return;
        }
        $controller->addSubscriber($this);

        $parser = $hc->controller->container->get(ExpressionParser::class);
        $matched = [];
        foreach ($hc->descendantTargets() as [$target, $instructions]) {
            foreach ($instructions as $instruction) {
                $from = $instruction->from ?? null;
                if (is_string($from) && $parser instanceof ExpressionParser) {
                    $from = $parser->parse($from, ExpressionType::IsProperty);
                }
                if (!$from instanceof Expression || !ValidationPropertyInfo::hasValidateBehavior($from)) {
                    continue;
                }
                $resolved = ValidationPropertyInfo::fromExpression($from, $scope);
                if ($resolved === null) {
                    continue;
                }
                [$object, $propertyName] = $resolved;
                foreach ($controller->results as $result) {
                    if ($result->valid || $result->object !== $object || $result->propertyName !== $propertyName) {
                        continue;
                    }
                    $node = $target instanceof \Dom\Node ? $target : $target->start;
                    $matched[] = new ValidationResultTarget(
                        $result,
                        $node instanceof \Dom\Element ? [$node] : [],
                    );
                }
            }
        }
        $this->errors = $matched;
    }

    public function handleValidationEvent(ValidationEvent $event): void
    {
        $host = $this->hydrationContext?->hostElement;
        $this->errors = array_values(array_filter(
            $this->errors,
            fn (ValidationResultTarget $t) => !in_array($t->result, array_map(fn ($x) => $x->result, $event->removedResults), true),
        ));
        foreach ($event->addedResults as $rt) {
            if ($rt->result->valid) {
                continue;
            }
            if ($host === null) {
                $this->errors[] = $rt;
                continue;
            }
            $targets = array_filter($rt->targets, fn (\Dom\Element $e) => $host->contains($e));
            if ($targets !== []) {
                $this->errors[] = new ValidationResultTarget($rt->result, array_values($targets));
            }
        }
    }

}
