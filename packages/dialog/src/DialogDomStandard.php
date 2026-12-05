<?php

declare(strict_types=1);

namespace Aurelia\Dialog;



/**
 * The DOM structure created by DialogDomRendererStandard: `$root` is the
 * `<dialog>` element and `$contentHost` the `<div>` the component renders
 * into.
 */
final class DialogDomStandard
{
    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        public readonly \Dom\Element $root,
        public readonly \Dom\Element $contentHost,
        public readonly DialogController $controller,
        public readonly array $options = [],
    ) {
        $overlayStyle = $options['overlayStyle'] ?? null;
        if ($overlayStyle !== null) {
            $this->setOverlayStyle($overlayStyle);
        }
    }

    /**
     * @param string|array<string, string> $css
     */
    public function setOverlayStyle(string|array $css): void
    {
        if (is_array($css)) {
            $css = implode(';', array_map(
                static fn (string $prop, string $value): string => "$prop: $value",
                array_keys($css),
                $css,
            ));
        }
        $style = ($this->root->ownerDocument
            ?? throw new \LogicException('Dialog element is not attached to a document.'))
            ->createElement('style');
        $style->textContent = ":modal::backdrop{{$css}}";
        $this->root->insertBefore($style, $this->root->firstChild);
    }
}
