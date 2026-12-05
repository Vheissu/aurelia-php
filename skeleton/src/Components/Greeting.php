<?php

declare(strict_types=1);

namespace App\Components;

use Aurelia\RuntimeHtml\Bindable;

final class Greeting
{
    #[Bindable]
    public string $who = 'World';
}
