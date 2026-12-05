<?php

declare(strict_types=1);

namespace Aurelia\I18n\Resources;

use Aurelia\I18n\I18N;
use Aurelia\RuntimeHtml\CustomAttribute;
use Aurelia\RuntimeHtml\HydrationContext;

/**
 * `t` attribute — translates into the host element. Supported forms:
 *   t="key"                    -> textContent
 *   t="[html]key"              -> innerHTML (unescaped)
 *   t="[title,placeholder]key" -> attributes
 *   t="[text]key" / [prepend] / [append]
 *   t="k1;[title]k2"           -> multiple, `;`-separated
 * `t.bind` binds the spec expression; `t-params.bind` supplies params.
 * The DOM write happens at `attached` — after all bindings have bound —
 * which in the SSR pipeline precedes the deferred flush.
 */
#[CustomAttribute(name: 't', bindables: ['value'])]
final class TCustomAttribute
{
    public string $value = '';

    public function __construct(
        private readonly ?I18N $i18n = null,
        private readonly ?HydrationContext $hydrationContext = null,
    ) {
    }

    public function attached(): void
    {
        // the write defers to the flush phase so `t-params` (bound later
        // on the same element) and any write-backs are in place
        $session = $this->hydrationContext?->controller?->session;
        $host = $this->hydrationContext?->hostElement;
        if ($session === null || $host === null) {
            return;
        }
        $session->deferCallback(function () use ($host) {
            $this->write($host);
        });
    }

    private function write(\Dom\Element $host): void
    {
        $i18n = $this->i18n;
        if ($i18n === null || $this->value === '') {
            return;
        }
        $params = TParamsRegistry::get($host);
        foreach (explode(';', $this->value) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $targets = ['text'];
            $key = $part;
            if (preg_match('/^\[([^\]]+)\](.*)$/s', $part, $m) === 1) {
                $targets = array_map('trim', explode(',', $m[1]));
                $key = trim($m[2]);
            }
            $translated = $i18n->tr($key, $params);
            foreach ($targets as $target) {
                switch ($target) {
                    case 'text':
                        $host->textContent = $translated;
                        break;
                    case 'html':
                        // replace children with parsed markup
                        $doc = $host->ownerDocument;
                        if ($doc === null) {
                            break;
                        }
                        while ($host->firstChild !== null) {
                            $host->removeChild($host->firstChild);
                        }
                        $frag = $doc->createDocumentFragment();
                        try {
                            $frag->appendXml('<t-root>' . $translated . '</t-root>');
                            $root = $frag->firstChild;
                            while ($root !== null && $root->firstChild !== null) {
                                $frag->appendChild($root->firstChild);
                            }
                            if ($root !== null) {
                                $frag->removeChild($root);
                            }
                            $host->appendChild($frag);
                        } catch (\DomException|\ValueError) {
                            $host->textContent = $translated;
                        }
                        break;
                    case 'prepend':
                        $doc = $host->ownerDocument;
                        if ($doc !== null) {
                            $host->insertBefore($doc->createTextNode($translated), $host->firstChild);
                        }
                        break;
                    case 'append':
                        $doc = $host->ownerDocument;
                        if ($doc !== null) {
                            $host->appendChild($doc->createTextNode($translated));
                        }
                        break;
                    default:
                        $host->setAttribute($target, $translated);
                        break;
                }
            }
        }
    }
}
