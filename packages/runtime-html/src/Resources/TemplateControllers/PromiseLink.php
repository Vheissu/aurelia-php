<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\TemplateControllers;

use Aurelia\RuntimeHtml\Controller;

/**
 * Locate the enclosing `promise` controller from a nested
 * pending/then/catch hydration site.
 * @internal
 */
final class PromiseLink
{
    public static function find(Controller $hydratingController): ?object
    {
        $c = $hydratingController->parent;
        while ($c !== null) {
            if ($c->viewModel instanceof PromiseController) {
                return $c->viewModel;
            }
            $c = $c->parent;
        }
        return null;
    }
}
