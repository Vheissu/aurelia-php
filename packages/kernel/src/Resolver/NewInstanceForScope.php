<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Resolver;

use Aurelia\Kernel\Container;
use Aurelia\Kernel\InstanceProvider;

/**
 * Resolves a new instance of the key and registers it (disposable) with the
 * requesting container, so subsequent resolutions in that scope get the same one.
 */
final class NewInstanceForScope extends ClosureResolver
{
    public function __construct(mixed $key)
    {
        parent::__construct($key, static function (mixed $key, Container $handler, Container $requestor): object {
            $instance = NewInstance::create($key, $handler, $requestor);
            $requestor->registerResolver($key, new InstanceProvider(is_string($key) ? $key : null, $instance), true);
            return $instance;
        });
    }
}
