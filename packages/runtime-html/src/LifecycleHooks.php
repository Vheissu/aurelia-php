<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Marks a class as a global lifecycle-hooks provider. Instances are created
 * per controller and may implement methods like `created`,
 * `hydrating`, `hydrated`, `binding`, `bound`, `attaching`, `attached`,
 * `detaching`, `unbinding`, `dispose`.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class LifecycleHooks
{
}
