# Testing

## Fixture — render one template

```php
use Aurelia\Testing\Fixture;

$f = Fixture::create(
    '<greeting who.bind="name"></greeting>',
    ['name' => 'Team'],                // object | assoc array | class-string | null
    [Greeting::class],                 // extra registrations
);
$f->html();      // rendered HTML
$f->text();      // text content
$f->query('p');  // ?Dom\Element (queryAll() for a list)
$f->assertHtml('<p>Hello, TEAM!</p>'); // whitespace-insensitive
```

For Twig views, `Fixture::twig('<greeting :who="name"></greeting>', ['name' => 'Team'])` — same arguments; it throws without `aurelia/twig`.

## Request-level — the whole app

```php
$au = require dirname(__DIR__) . '/aurelia.php';
$r = $au->handle(new Request('POST', '/contact', post: ['email' => 'a@b.c']));
$this->assertSame(200, $r->status);
$this->assertStringContainsString('Thanks', $r->body);
```

`Request` takes `method`, `path`, `query`, `headers`, `body`, `post`, `attributes`. `Response` exposes `status`, `headers`, `body`. Call `aurelia.php` per test for a fresh container, or reuse the instance — `handle()` creates a per-request child container either way.
