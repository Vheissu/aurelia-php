<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * A template view engine. Implementations render an element definition's
 * template to a string — the framework inserts the result into the DOM
 * host (or render location, or wraps it in the host tag for
 * `renderComponent`). Engines are registered into `ViewEngines` by their
 * package's configuration (e.g. `TwigConfiguration` registers 'twig').
 */
interface ViewEngineInterface
{
    /**
     * Render the controller's element template.
     *
     * Called once per element activation, between `attaching` and
     * `attached` — state changed in `binding`/`bound`/`attaching` (and
     * router `loading`) shows in the output; changes made in `attached`
     * do not.
     *
     * @param array<string, string> $slots slot name => rendered HTML
     */
    public function render(Controller $controller, array $slots): string;
}
