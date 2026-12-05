<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;

use Aurelia\Kernel\DI;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\HydrationContext;

/**
 * `<validation-container>` — wraps a region so its subscribers render
 * `errors` for results whose targets are inside the host. Ported as a
 * static rendering (shadow DOM + slots like the TS definition).
 */
#[CustomElement(
    name: 'validation-container',
    template: "<au-slot></au-slot><au-slot name='secondary'><span repeat.for=\"error of errors\">\${error.result.message}</span></au-slot>",
    bindables: ['controller', 'errors'],
    shadowOptions: ['mode' => 'open'],
)]
final class ValidationContainerCustomElement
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
        if ($this->controller === null) {
            $container = $this->hydrationContext?->controller?->container;
            if ($container !== null) {
                /** @var ValidationController|null $controller */
                $controller = $container->get(DI::optional(ValidationController::class));
                $this->controller = $controller;
            }
        }
        $this->controller?->addSubscriber($this);

        // seed from results produced before this element subscribed —
        // the same descendant `& validate` scan `validation-errors` does
        $controller = $this->controller;
        $hc = $this->hydrationContext;
        $scope = $hc?->controller?->scope;
        $host = $hc?->hostElement;
        if ($controller === null || $hc === null || !$scope instanceof \Aurelia\Runtime\Scope || $host === null) {
            return;
        }
        $parser = $hc->controller->container->get(\Aurelia\ExpressionParser\ExpressionParser::class);
        foreach ($hc->descendantTargets() as [$target, $instructions]) {
            foreach ($instructions as $instruction) {
                $from = $instruction->from ?? null;
                if (is_string($from) && $parser instanceof \Aurelia\ExpressionParser\ExpressionParser) {
                    $from = $parser->parse($from, \Aurelia\ExpressionParser\ExpressionType::IsProperty);
                }
                if (!$from instanceof \Aurelia\ExpressionParser\Ast\Expression
                    || !ValidationPropertyInfo::hasValidateBehavior($from)
                ) {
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
                    $this->errors[] = new ValidationResultTarget(
                        $result,
                        $node instanceof \Dom\Element ? [$node] : [],
                    );
                }
            }
        }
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
            $targets = $host === null ? $rt->targets
                : array_values(array_filter($rt->targets, fn (\Dom\Element $e) => $host->contains($e)));
            if ($targets !== []) {
                $this->errors[] = new ValidationResultTarget($rt->result, $targets);
            }
        }
    }
}
