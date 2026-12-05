<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;

/**
 * Renders per-field messages next to their targets: maintains a
 * `<div validation-result-container>` sibling after each target element
 * containing `<span validation-result-id="N">message</span>` nodes.
 * In the SSR port this is a static rendering — writes happen at
 * `validate()` time.
 */
final class ValidationResultPresenterService
{
    private const CONTAINER_ATTR = 'validation-result-container';
    private const RESULT_ATTR = 'validation-result-id';

    public function handleValidationEvent(ValidationEvent $event): void
    {
        foreach ($event->removedResults as $rt) {
            $this->remove($rt->targets, $rt->result);
        }
        foreach ($event->addedResults as $rt) {
            $this->add($rt->targets, $rt->result);
        }
    }

    /** @param list<\Dom\Element> $targets */
    public function add(array $targets, \Aurelia\Validation\ValidationResult $result): void
    {
        if ($result->valid) {
            return;
        }
        $doc = $targets[0]->ownerDocument ?? null;
        if ($doc === null) {
            return;
        }
        foreach ($targets as $target) {
            $container = $this->getMessageContainer($target);
            $span = $doc->createElement('span');
            $span->setAttribute(self::RESULT_ATTR, (string) $result->id);
            $span->textContent = (string) $result->message;
            $container->appendChild($span);
        }
    }

    /** @param list<\Dom\Element> $targets */
    public function remove(array $targets, \Aurelia\Validation\ValidationResult $result): void
    {
        foreach ($targets as $target) {
            $container = $target->parentElement?->querySelector('[' . self::CONTAINER_ATTR . ']');
            $container?->querySelector('[' . self::RESULT_ATTR . '="' . $result->id . '"]')?->remove();
        }
    }

    private function getMessageContainer(\Dom\Element $target): \Dom\Element
    {
        $parent = $target->parentElement;
        $existing = $parent?->querySelector('[' . self::CONTAINER_ATTR . ']');
        if ($existing !== null) {
            return $existing;
        }
        $doc = $target->ownerDocument;
        if ($doc === null) {
            throw new \LogicException('validation target is not attached to a document');
        }
        $container = $doc->createElement('div');
        $container->setAttribute(self::CONTAINER_ATTR, '');
        $parent?->appendChild($container);
        return $container;
    }
}
