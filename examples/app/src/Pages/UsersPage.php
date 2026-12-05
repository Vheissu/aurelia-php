<?php

declare(strict_types=1);

namespace Examples\App\Pages;

final class UsersPage
{
    /** @var list<array{id: int, name: string, bio: string}> */
    public array $users = [
        ['id' => 1, 'name' => 'Ada Lovelace', 'bio' => 'Wrote the first algorithm intended for a machine'],
        ['id' => 2, 'name' => 'Grace Hopper', 'bio' => 'Pioneered compilers and popularised machine-independent languages'],
        ['id' => 3, 'name' => 'Alan Turing', 'bio' => 'Formalised computation and broke the Enigma'],
    ];

}
