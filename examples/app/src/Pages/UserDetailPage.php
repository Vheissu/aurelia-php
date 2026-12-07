<?php

declare(strict_types=1);

namespace Examples\App\Pages;

use Aurelia\Dialog\DialogService;
use Aurelia\Router\RouteNode;
use Aurelia\RuntimeHtml\Request;
use Aurelia\RuntimeHtml\ResponseContext;
use Examples\App\Components\ConfirmDelete;

final class UserDetailPage
{
    /** @var array<int, array{name: string, bio: string, registered: int}> */
    private const USERS = [
        1 => ['name' => 'Ada Lovelace', 'bio' => 'Wrote the first algorithm intended for a machine', 'registered' => 1704067200],
        2 => ['name' => 'Grace Hopper', 'bio' => 'Pioneered compilers and popularised machine-independent languages', 'registered' => 1735689600],
        3 => ['name' => 'Alan Turing', 'bio' => 'Formalised computation and broke the Enigma', 'registered' => 1767225600],
    ];

    public string $id = '';
    public string $name = '';
    public string $bio = '';
    public int $registered = 0;
    public bool $back = false;

    public function __construct(
        private readonly ?Request $request = null,
        private readonly ?DialogService $dialogs = null,
        private readonly ?ResponseContext $response = null,
    ) {
    }

    public function loading(array $params, RouteNode $next, ?RouteNode $current): void
    {
        $this->id = (string) ($params['id'] ?? '');
        $user = self::USERS[(int) $this->id] ?? null;
        if ($user === null) {
            $this->response?->status(404);
        }
        $this->name = $user['name'] ?? 'Unknown user';
        $this->bio = $user['bio'] ?? '';
        $this->registered = $user['registered'] ?? 0;
        // ?back=1 shows the explicit back link (query param demo)
        $this->back = ($this->request?->query['back'] ?? null) === '1';
        // ?confirm=delete opens a confirm dialog on top of the page
        if (($this->request?->query['confirm'] ?? null) === 'delete' && $user !== null) {
            $this->dialogs?->open([
                'component' => ConfirmDelete::class,
                'model' => ['id' => (int) $this->id, 'name' => $this->name],
            ]);
        }
    }
}
