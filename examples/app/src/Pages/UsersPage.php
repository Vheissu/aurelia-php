<?php

declare(strict_types=1);

namespace Examples\App\Pages;

use Aurelia\RuntimeHtml\Request;
use Aurelia\State\Store;

final class UsersPage
{
    /** @var list<array{id: int, name: string, bio: string}> */
    public array $users = [
        ['id' => 1, 'name' => 'Ada Lovelace', 'bio' => 'Wrote the first algorithm intended for a machine'],
        ['id' => 2, 'name' => 'Grace Hopper', 'bio' => 'Pioneered compilers and popularised machine-independent languages'],
        ['id' => 3, 'name' => 'Alan Turing', 'bio' => 'Formalised computation and broke the Enigma'],
    ];

    public function __construct(
        private readonly ?Request $request = null,
        private readonly ?Store $store = null,
    ) {
    }

    public function loading(): void
    {
        // ?add=n increments the cart count for this request
        $add = $this->request?->query['add'] ?? null;
        if (is_string($add) && $add !== '') {
            $this->store?->dispatch('add');
        }
    }
}
