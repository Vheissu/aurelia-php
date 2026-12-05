<?php

declare(strict_types=1);

namespace Examples\App;

use Aurelia\Router\Route;
use Examples\App\Pages\ContactPage;
use Examples\App\Pages\HomePage;
use Examples\App\Pages\NotFoundPage;
use Examples\App\Pages\UserDetailPage;
use Examples\App\Pages\UsersPage;

// ?lang= handling lives in Hooks\LocaleHooks (router `loading` hook) —
// the root component itself is not a route node, so its own `loading`
// would never be invoked.

#[Route(path: '', routes: [
    ['path' => '', 'component' => HomePage::class, 'id' => 'home', 'title' => 'Home'],
    ['path' => 'users', 'component' => UsersPage::class, 'id' => 'users', 'title' => 'Users'],
    ['path' => 'users/:id', 'component' => UserDetailPage::class, 'id' => 'user', 'title' => 'User'],
    ['path' => 'contact', 'component' => ContactPage::class, 'id' => 'contact', 'title' => 'Contact'],
], fallback: NotFoundPage::class)]
final class MyApp
{
    public int $generatedAt;

    public function __construct()
    {
        $this->generatedAt = time();
    }
}
