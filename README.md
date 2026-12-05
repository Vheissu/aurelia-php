# Aurelia PHP

Aurelia reimagined in idiomatic PHP — the framework's conventions and
capabilities (components, bindings, template controllers, routing,
validation, i18n, state, dialogs, an HTTP client) written the way a
PHP developer expects, rendered to HTML on the server. There is no
client runtime, and it is not JS-compatible.

Twig is the default view language (via `aurelia/twig`). Aurelia's own
`.html` template syntax (`${expr}`, `attr.bind`, `if.bind`) remains
fully supported — a component picks its engine by template file
extension.

Concepts come from the Aurelia 2 TypeScript framework
([aurelia/aurelia](https://github.com/aurelia/aurelia)); the API is PHP.

## Requirements

- PHP 8.5+ with `ext-dom`, `ext-intl`, `ext-mbstring` (`ext-curl` for the fetch client)
- Composer 2

## New project

```sh
php /path/to/aurelia-php/packages/cli/bin/aurelia new my-app --local=/path/to/aurelia-php
cd my-app && composer install
vendor/bin/aurelia serve --port 8080
```

`new` copies the `skeleton/` starter app (aurelia/app, type project)
and `--local` points its composer repositories at your checkout. Once
the packages are on Packagist, `--local` is unnecessary.

The skeleton boots through `aurelia.php` at the project root, which
returns the configured `Aurelia` instance — the front controller, the
tests and the CLI (`routes`, `optimize`) all read it. It discovers
resources by convention and switches to a generated manifest when
`aurelia optimize` has written one.

## Agent skills

The skeleton ships `.agents/skills/aurelia-php/` — a skill with
reference docs covering the API. `aurelia skills:install` copies it to
agent config dirs (`--agent=claude|codex|cursor|devin|all`; Cursor gets
a single `.mdc` rule).

## Quick start

```php
use Aurelia\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Request;

#[CustomElement(name: 'my-app', template: '<h1>Hello {{ name }}</h1>', viewEngine: 'twig')]
final class App
{
    public string $name = 'world';
}

$app = (new Aurelia())->app(App::class, '<!doctype html><html><body><my-app></my-app></body></html>');
$response = $app->handle(Request::fromGlobals());
$response->send();
```

## Components and templates

The convention is a plain class next to a template of the same kebab
name — no attribute needed. `UserCard.php` + `user-card.html.twig`
renders as `<user-card>` (`user-card.twig`, `UserCard.html.twig` and
`UserCard.twig` match too). A `user-card.html` file instead makes it an
Aurelia-syntax view. A standalone template file — `hello-el.html.twig`
or `hello-el.html` — is a template-only element. Suffixes mark other
resources: `*ValueConverter`, `*BindingBehavior`,
`*CustomAttribute`, `*TemplateController`, `*CustomElement`. Only
properties marked `#[Bindable]` bind on attribute-less classes.

`#[CustomElement]` (or a static `$au` definition, or
`ElementComponentDefinition::create`) remains the explicit form:

```php
#[CustomElement(name: 'user-card', template: '<article><h2>${name}</h2></article>', bindables: ['name'])]
final class UserCard {}
```

`template:` accepts an inline template (`viewEngine: 'twig'` marks it
as Twig; the default is the Aurelia syntax) and `templateFile:` resolves
a template file next to the class file. `#[Bindable]` on a property also
declares bindables. `<template as-custom-element>` declares local
elements and `<import from="x.html">` imports HTML-only elements
relative to the template file (or by absolute path / class-string) —
both are `.html`-view features.

## Discovery

`$au->discover($dir, $namespace)` scans a PSR-4 directory once and
registers every resource it finds — convention-named classes plus
unclaimed template files as template-only elements (hyphenated `.twig`
stems and `.html`; `_`-prefixed files are partials). In production,
`aurelia optimize` writes `aurelia-manifest.php` and
`$au->useManifest($path)` registers from it without scanning:

```php
$manifest = __DIR__ . '/aurelia-manifest.php';
is_file($manifest)
    ? $au->useManifest($manifest)
    : $au->discover(__DIR__ . '/src', 'App\\');
```

Later registrations override earlier ones for the same resource name,
and child-container resources shadow parent ones — an app `upper`
converter replaces the built-in.

## Twig views

Twig templates are ordinary `.twig` files — `{% if %}`, `{% for %}`,
`{{ expr }}`, `{% extends %}`/`{% include %}` all work. Aurelia adds
component tags, slots and helpers.

Component tags are hyphenated lowercase names; `:attr` binds an
expression, `attr` is a static string (with `{{ }}` interpolation), a
bare attribute is `true`:

```twig
<user-card :user="u" title="Hi {{ who }}" disabled />
<au-viewport />
<au-compose :component="comp" :model="m" />
```

`{% block name %}`…`{% endblock %}` inside a component tag is a named
slot; other content is the default slot. Inside the component's own
template: `{{ slot() }}`, `{{ slot('header') }}`, `has_slot('header')`.

Every value converter visible from the component is a filter —
`{{ name|upper }}`, `{{ items|count }}`, `{{ bio|truncate(40) }}`, user
converters included. Twig core filters win name clashes (`upper`,
`date`, `sort`, `map`, `default`, …). Functions: `slot`/`has_slot`,
`path`/`is_active`/`viewport` (router), `errors` (validation), `state`
(stores). The `t`/`nf`/`df`/`rt` i18n converters come through as
filters: `{{ 'home.title'|t }}`.

Twig views render once, between `attaching` and `attached`: view-model
mutations in `attached` are not visible. A routed page's
`canLoad`/`loading` hooks run before anything renders, so markup above
`<au-viewport>` sees the state they set — except pages picked by a
viewport `default`, fallback/404 pages, and components whose constructor
injects `\Dom\Element`, which run their hooks when their viewport
renders.

## Aurelia template syntax (`.html`)

The sections below describe the `.html` view language — fully supported
alongside Twig and required for `<template as-custom-element>`,
`<import>`, binding commands (`value.bind="x & validate"`) and template
controller attributes.

### Bindings

`${expr}` interpolations; `prop.bind`, `.one-time`, `.to-view`,
`.from-view`, `.two-way`; `attr.attr`, `.class`, `.style`, `ref`,
`...$attrs` / `...$bindables` / `...x` spreads; value converters
(`expr | upper:arg`) and binding behaviors (`expr & behavior`).

Expressions use PHP rules, not JavaScript rules. PHP truthiness
(`[]`, `"0"`, `""`, `0`, `0.0`, `null` are falsy); `&&`/`||` return
bool; Elvis `a ?: b` for defaults (with `??` for null-only);
`==`/`!=` are PHP 8 loose, `===`/`!==` strict (`1 === 1.0` is false);
`+` adds numbers, concatenates when either side is a non-numeric
string, and unions arrays; `/` and `%` surface `DivisionByZeroError`;
`typeof` is `get_debug_type()`; `x instanceof y` takes a
class-string; `key in x` tests array keys / public members. Missing
members evaluate to `null`; non-public members raise an error. There
are no JS shims — no `.length`, no `Math`/`JSON`, `new` and `void`
are parse errors.

Built-in converters replace the shim methods: `upper`, `lower`,
`ucfirst`, `title`, `trim`, `count`, `json`, `number`, `date`,
`join`, `split`, `slice`, `first`, `last`, `keys`, `values`,
`reverse`, `sort`, `filter`, `map`, `default`, `truncate`, `abs`,
`round`, `floor`, `ceil`, `min`, `max`, `sum`, `sanitize`.

### Template controllers

`if`/`else-if`/`else`, `repeat.for` (lists, assoc arrays, iterators,
ints 0..n-1, `foreach`-style `[k, v]` destructuring, contextual props
`$index $key $first $last $even $odd $middle $length`), `with`,
`switch`/`case`/`default-case`/`fall-through`, `promise`/`pending`/`then`/`catch`
(synchronous semantics), `portal`, `au-slot` (named slots, fallback,
`$host`), `au-compose`, `let`, `show`, `focus`, `sanitize`.

## DI

`Aurelia\Kernel\Container` (PSR-11) with `Registration::{instance,
singleton, transient, callback, aliasTo}`, resolvers (`lazy`, `optional`,
`all`, `factory`, `newInstanceOf`, `newInstanceForScope`, `own`),
`#[Inject]`, `#[Singleton]`, `#[Transient]`, autowiring by constructor
types, `EventAggregator`. Components get child containers when they
declare dependencies.

## App and requests

`Aurelia::app($component, $document?, $host?)` mounts the root;
`handle(Request): Response` runs the whole pipeline inside a per-request
child container — `Request` is registered in it and injectable.
`Response` carries status/headers/body (`->send()`). `AppTask::{creating,
hydrating, hydrated, activating, activated}` hooks run around the render.
No request state lives in statics, so the same `Aurelia` instance is safe
in long-running workers.

## Router

```php
#[Route(path: '', routes: [
    ['path' => '', 'component' => Home::class, 'title' => 'Home'],
    ['path' => 'users/:id', 'component' => UserPage::class, 'id' => 'user'],
], fallback: NotFoundPage::class)]
```

`handle()` resolves the request path (minus base path) into a route tree;
`<au-viewport>` renders the matched component in either view language
(nested via child routes,
siblings via `a+b`, `default` for empty paths). Route- and viewport-level
`fallback` renders with 404; `redirectTo` rewrites; `canLoad`/`loading`
hooks run before anything renders — all `canLoad` top-down, then all
`loading` top-down (`false` → 403, string → 302) — so pages can set
state the whole response sees;
`Router::redirect($path)` works from anywhere. `load`/`href` attributes
generate URLs (`load="users/42"`, `load="route: user; params.bind:
{id: 42}"`), `active.bind` writes back active state, `activeClass`
option. Bare paths are relative to the current route context —
`../x` selects the parent context, `/x` the root. Route ids resolve
through ancestor contexts and generate URLs relative to where they
resolve; params matching path segments fill the path, the rest become
query string. Injectables: `Router`, `CurrentRoute`, `RouteContext`.
In Twig views, `path(route, params)` builds URLs (route id, path, or
component class) and `is_active(route, params)` reports active state —
`{{ path('user', {id: u.id}) }}`.

## Validation

```php
$rules = $container->get(ValidationRules::class);
$rules->on($form)
    ->ensure('name')->required()
    ->ensure('email')->required()->email();
```

`aurelia/validation`: fluent rules, `then`/`when`/`tag`/`displayName`/
`withMessage`/`withMessageKey`, class and object registration, groups.
`aurelia/validation-html`: `& validate` binds inputs to a request-scoped
`ValidationController` (resolve it with `newInstanceForScope` injection),
`validation-errors` lists a subtree's errors, `validation-container`
wraps a region, `ValidationResultPresenterService` renders
per-field message containers. In Twig views there are no `& validate`
bindings — validate in `loading()` (`addObject($form)` + `validate()`)
and loop `errors(object, property)` for message strings.

`aurelia/validation-i18n` routes messages and display names through
`aurelia/i18n` — register `ValidationI18nConfiguration::customize()`
instead of `ValidationHtmlConfiguration` and translate keys such as
`required` or `validation.required` (with `defaultNamespace`/
`defaultKeyPrefix`). Rules must come from the container
(`$container->get(ValidationRules::class)`); `new ValidationRules()`
uses the stock English provider.

## Dialog

`aurelia/dialog` renders native `<dialog open>` elements at the end of
`<body>`, stacked in open order:

```php
$au->register(DialogConfiguration::customize());

final class UserPage
{
    public function __construct(private readonly DialogService $dialogs) {}

    public function loading(array $params, RouteNode $next, ?RouteNode $current): void
    {
        $this->dialogs->open(['component' => ConfirmDelete::class, 'model' => ['id' => 2]]);
    }
}
```

`DialogService::open()` is synchronous — dialogs are queued during the
request and materialized by the `activated` AppTask, so `open()` works
in `loading()` and returns a `DialogOpenResult` (`opened`,
`wasCancelled`, `status`, `value`, `controller`). The component gets
`activate($model)`, `canActivate($model)` (false suppresses the render),
and an injectable `DialogController` (`settings`, `model`,
`ok()/cancel()/error()`). `DialogService` is request-scoped.

## Fetch client

`aurelia/fetch-client` — a synchronous `HttpClient` on ext-curl with a
four-phase interceptor chain (`request`/`requestError`/`response`/
`responseError`):

```php
$au->register(FetchClientConfiguration::customize(function (HttpClientConfiguration $c) {
    $c->useStandardConfiguration()->withBaseUrl('https://api.example.com');
}));

$users = $http->get('/users')->json();
```

`get/post/put/patch/delete` + `fetch($input, $init)`; `Response` has
`status`, `ok`, `headers`, `text()`, `json()`. Bundled interceptors:
`withRetry([...])` (fixed/incremental/exponential/random strategies —
delays really sleep) and `withCache([...])` (in-memory GET cache).
`rejectErrorResponses()` throws `FetchClientException` carrying
`$e->response` on non-2xx. `Transport` is a process singleton and
`HttpClient` is transient — no request data leaks between requests; swap
in a fake `Transport` for tests.

## i18n

`aurelia/i18n`: `I18N` (`tr`, `setLocale`, `nf`, `df`, `rt`,
`negotiate`), in Twig views `| t` / `| nf` / `| df` / `| rt` filters
(`{{ 'home.title'|t({name: n}) }}`), in `.html` views the `t` attribute
(`t="key"`, `t="[html]key"`,
`t="[title,placeholder]key"`, `t.bind`, `t-params.bind`, `[prepend]`/
`[append]`, `;`-separated multi-key), `| t` / `| nf` / `| df` / `| rt`
converters and `& t` / `& nf` / `& df` behaviors, `MessageFormatter`
plurals, `fallbackLng` chains, `resourcesPath` `{lng}/{ns}.json` loading.
Locale is request-scoped: two requests with different `Accept-Language`
render different languages.

## State

`aurelia/state`:

```php
$au->register(StateDefaultConfiguration::init(['count' => 0],
    static function (array $s, $action) { return $action === 'inc' ? ['count' => $s['count'] + 1] : $s; }));

#[CustomElement(name: 'x', template: '<b>${count & state}</b>')]
final class X {
    #[FromState(static function (array $s) { return $s['count']; })]
    public int $count = 0;
}
```

The `Store` is request-scoped — each request gets a fresh copy of the
initial state, so dispatches never leak between requests. In Twig views
`state()` / `state('name')` reads the store's state at render time. In
`.html` views: `.state` command, `& state` behavior (optional store
name), `.dispatch` (compiles but is stripped — no DOM events
server-side). Named stores via `initStore($name, ...)`.

## Testing

`Aurelia\Testing\Fixture::create($template, $component?, $registrations?)`
renders an `.html` fragment and offers `html()`, `text()`, `query()`,
`assertHtml()` (normalizing comparisons); `Fixture::twig(...)` does the
same for Twig templates. Request-level tests call
`$au->handle(new Request('GET', '/path', query: [...], post: [...]))`
directly against the app's `aurelia.php`.

## CLI

`php packages/cli/bin/aurelia` in this repo, `vendor/bin/aurelia` in an
app. Commands that boot the app read `aurelia.php` at the project root,
which returns the configured `Aurelia` instance (or a callable).

```sh
aurelia new my-app --local=/path/to/aurelia-php   # scaffold the skeleton
aurelia make:page About --route=about             # class + template (+ #[Route])
aurelia make:component|attribute|template-controller|value-converter|binding-behavior <Name>
aurelia routes                                    # route table
aurelia optimize / optimize:clear                 # write/remove aurelia-manifest.php
aurelia serve [--host] [--port]                   # php -S on public/
aurelia skills:install [--agent=claude|codex|cursor|devin|all]
```

`make:*` writes `*.html.twig` templates by default (`--html` for the
Aurelia syntax) and prints a hint for wiring routes by hand —
registration is never automatic. `skeleton/` is the starter app the
`new` command copies.

## Differences from Aurelia JS

- **Server-rendered, idiomatic PHP.** Not JS-compatible — the JS runtime
  is the conceptual reference, not a bug-for-bug target.
- **Twig is the default view language.** `.html.twig`/`.twig` templates
  render through `twig/twig`; the `.html` Aurelia syntax stays supported.
  Both engines mix freely except projecting content *into* a Twig
  component from an `.html` template (a coded error).
- **One-pass render + deferred flush.** Bindings evaluate once;
  DOM-writing leaf bindings write in a flush phase after `attached`, so
  state changed in `bound`/`attached` still appears in output. Writes
  deferred by content activated after the flush (dialogs) run
  immediately.
- **Events stripped.** `.trigger`/`.delegate`/`.dispatch` compile but
  render nothing — there is no event loop server-side.
- **Public members only.** Templates may read/write declared public
  properties and methods; private/protected access throws, unknown
  properties throw `UnknownBindableTarget` (no dynamic properties).
- **`null` for `undefined`.** Missing params/values surface as `null`.
- **Expressions are PHP.** PHP truthiness and operators (`0.1 + 0.2`
  renders `0.3`, `'0'` is falsy, `[] && x` is false); Elvis `?:`;
  `typeof` returns `get_debug_type()`; `new`/`void` are parse errors;
  no `.length`/method shims or JS globals — use converters instead.
- **Value converters are the string/array API.** `x | upper`,
  `items | count`, `items | filter:(v => v > 0) | sort`, etc.
- **`promise` is synchronous.** `then`/`catch` views resolve in the same
  pass; `pending` never materialises.
- **`#[FromState]` needs `static function ()`**, not `static fn` — PHP
  rejects arrow functions in attribute arguments.
- **Root `<template>` surrogates** cannot carry a template controller;
  wrap the markup in a real root element.
- **Custom elements are not void** in HTML5 — `<my-el>` must be closed:
  `<my-el></my-el>`.
- **Route ids resolve through ancestor contexts.** Aurelia JS only looks
  in the current context's child routes. `context.bind: null` is not
  supported; use `/x` to target the root.
- **Dialogs and the fetch client are synchronous.** `open()` returns a
  result object, not a promise; `get()` blocks.

## Running the example

```sh
php -S 127.0.0.1:8080 -t examples/app/public examples/app/public/index.php
```

`examples/app` is a convention-style app (aurelia.php + discovery +
class/template pairs; Twig views plus one `.html` component to show
mixing). Routes: `/` home, `/users` list (`?add=` dispatches a store
action from `loading()`), `/users/:id` detail (`?back=1`
flag, `?confirm=delete` opens a native `<dialog>`), `/contact` form
(POST validation + PRG redirect), `?lang=en|de` or Accept-Language
switching — including localized validation messages via
validation-i18n — anything else → styled 404 via fallback.

## Running tests

```sh
composer test                    # full suite
vendor/bin/phpunit --testsuite router   # one package
composer analyse                 # PHPStan level 8
```
