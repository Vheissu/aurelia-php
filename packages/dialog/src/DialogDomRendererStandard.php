<?php

declare(strict_types=1);

namespace Aurelia\Dialog;



/**
 * The standard renderer: a native `<dialog open>` containing a content
 * `<div>`, appended to the dialog host.
 *
 * Recognised `options` keys:
 * - `modal` (bool, default true) — modal dialogs get `closedby` handling;
 *   kept for parity, markup is identical server-side.
 * - `closedby` ('any'|'closerequest'|'none') — emitted as the `closedby`
 *   attribute. `lock: true` or `keyboard: false` imply `none`.
 * - `lock` (bool) — shorthand for `closedby: 'none'`.
 * - `keyboard` (bool) — `false` implies `closedby: 'none'`.
 * - `overlayStyle` (string|array) — backdrop CSS written as
 *   `<style>:modal::backdrop{...}</style>` inside the dialog.
 * - `overlayClass` — class applied to the dialog for ::backdrop styling
 *   selectors in app CSS.
 */
final class DialogDomRendererStandard
{
    /**
     * @param array<string, mixed> $options
     */
    public function render(\Dom\Element $dialogHost, DialogController $controller, array $options = []): DialogDomStandard
    {
        $doc = $dialogHost->ownerDocument
            ?? throw new \LogicException('Dialog host element is not attached to a document.');
        $wrapper = $doc->createElement('dialog');
        $wrapper->setAttribute('open', '');
        $host = $doc->createElement('div');
        $wrapper->appendChild($host);

        $closedby = $options['closedby']
            ?? (($options['lock'] ?? false) || ($options['keyboard'] ?? true) === false ? 'none' : null);
        if (is_string($closedby)) {
            $wrapper->setAttribute('closedby', $closedby);
        }
        if (isset($options['overlayClass']) && is_string($options['overlayClass'])) {
            $wrapper->setAttribute('class', $options['overlayClass']);
        }

        $dialogHost->appendChild($wrapper);
        return new DialogDomStandard($wrapper, $host, $controller, $options);
    }
}
