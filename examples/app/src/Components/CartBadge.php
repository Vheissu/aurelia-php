<?php

declare(strict_types=1);

namespace Examples\App\Components;

/**
 * The one `.html` component in the app (Twig/.html mixing demo): its
 * `& state` binding stays live, so a cart dispatch from a routed page's
 * `loading()` still shows up in the badge this request.
 */
final class CartBadge
{
}
