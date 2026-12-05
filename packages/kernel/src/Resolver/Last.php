<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;

/**
 * Resolves the last registration of a key, or null when there is none.
 */
final class Last extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static function (mixed $key, Container $handler, Container $requestor): mixed {
            $all = $handler->getAll($key);
            return $all === [] ? null : $all[count($all) - 1];
        });
    }
}
