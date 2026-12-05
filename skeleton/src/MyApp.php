<?php

declare(strict_types=1);

namespace App;

use App\Pages\AboutPage;
use App\Pages\HomePage;
use App\Pages\NotFoundPage;
use Aurelia\Router\Route;

#[Route(path: '', routes: [
    ['path' => '', 'component' => HomePage::class, 'title' => 'Home', 'id' => 'home'],
    ['path' => 'about', 'component' => AboutPage::class, 'title' => 'About', 'id' => 'about'],
], fallback: NotFoundPage::class)]
final class MyApp
{
}
