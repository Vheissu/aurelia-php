# Aurelia PHP — agent notes

Aurelia reimagined in idiomatic PHP 8.5: Aurelia's conventions and
capabilities written the way a PHP developer expects, rendered to HTML
per request. There is no client runtime, and the framework is not
JS-compatible. The README's "Differences from Aurelia JS" section lists
where it departs from Aurelia 2.

## Commands

- `composer install`
- `composer test` — full PHPUnit suite (strict: failOnDeprecation,
  failOnWarning, failOnNotice, failOnRisky)
- `vendor/bin/phpunit --testsuite <name>` — one package
  (kernel, expression-parser, runtime, template-compiler, runtime-html,
  route-recognizer, router, validation, validation-html,
  validation-i18n, i18n, state, testing, aurelia, dialog,
  fetch-client, twig, cli, example)
- `composer analyse` — PHPStan level 8 over `packages/*/src`
- Example app:
  `php -S 127.0.0.1:8080 -t examples/app/public examples/app/public/index.php`
- CLI: `php packages/cli/bin/aurelia <command>` (e.g. `routes`,
  `optimize`); inside a scaffolded app it's `vendor/bin/aurelia`

## Layout

- `packages/<pkg>/src` + `packages/<pkg>/tests`; root `composer.json`
  maps every package's PSR-4 namespace (`Aurelia\<Pkg>`), tests live
  under `autoload-dev`
- `packages/dialog`, `packages/fetch-client`, `packages/validation-i18n`
  — the §5 packages; each has its own composer.json + README + suite
- `packages/twig` — the Twig view engine (default view language);
  `TwigConfiguration::create()` registers `Twig\Environment` as a root
  singleton and the `twig` engine. The runtime-html seam is
  engine-agnostic: `ElementComponentDefinition::$viewEngine`,
  `ViewEngines` registry, `Rendering::renderComponent()`; engine views
  render to a string between `attaching` and `attached` — `attached`
  mutations are not visible.
- `skeleton/` — the starter app `aurelia new` copies (aurelia/app, type
  project). `skeleton/AGENTS.md` and
  `skeleton/.agents/skills/aurelia-php/SKILL.md` are hand-authored —
  do not edit them; report inaccuracies to the maintainer. The
  `references/*.md` files under the same skill directory ARE
  maintained here — keep them accurate when APIs change.
- `examples/app` — runnable demo (aurelia.php boot file, src/Pages,
  src/Components, src/Hooks, i18n/, public/)
- `packages/cli` — the `aurelia` command line; commands that boot the
  app read `aurelia.php` at the project root (returns the configured
  `Aurelia` instance or a callable).
- The TypeScript framework ([aurelia/aurelia](https://github.com/aurelia/aurelia))
  is the reference for concepts and conventions; when porting, check
  the TS spec files in `packages/__tests__/src/` for expected output.

## Conventions

- `declare(strict_types=1)`, `final` classes, no `I`-prefix interfaces
  (interfaces have `Interface` suffix), PHPStan level 8 clean required
- Error codes: package-local enums (`XxxError`) + exceptions with
  `create()` statics, message `AURNNNN: ...`
- Resources self-register via PHP attributes: `#[CustomElement]`,
  `#[CustomAttribute]`, `#[TemplateController]`, `#[ValueConverter]`,
  `#[BindingBehavior]`, `#[BindingCommand]`, `#[AttributePattern]`,
  `#[LifecycleHooks]`, `#[Bindable]`, `#[Route]`
- App code convention (skeleton + example): plain class + same-kebab-name
  `.html.twig` template (`.html` for Aurelia syntax — never both),
  discovered via `$au->discover($dir, $namespace)`; attributes only when
  needed (`#[Route]`, `#[Bindable]`). Suffixes mark resource kinds
  (`*ValueConverter`, `*CustomAttribute`,
  `*TemplateController`, `*BindingBehavior`, `*CustomElement`);
  standalone hyphenated templates (`.twig`/`.html`) become
  template-only elements, `_`-prefixed files are partials.
  `aurelia optimize` writes `aurelia-manifest.php`;
  `$au->useManifest($path)` skips scanning.
- Twig specifics (`packages/twig`): a pre-lexer rewrites lowercase
  hyphenated tags into `au_element` calls — non-hyphenated tags like
  `<greeting>` are NOT component tags. `:attr="expr"` binds, `attr`
  is static, `{% block name %}` is a named slot. Converters become
  filters but Twig core filters win name clashes. Anything
  request-bound (i18n `|t`, `state()`, `errors()`, `path()`) must
  resolve through the render context's `_au` container, never a
  container captured at Environment build time — the Environment is
  shared across requests.
- `Request`/`Response` are readonly value objects

## Flush-phase rendering

Leaf bindings that write to the DOM (text/interpolation/content,
property/attribute/class/style, select/checked, spread-to-element)
evaluate once in a flush phase after the whole tree reaches `attached`,
in target order. Bind-time work stays at bind time: template controllers,
CE/CA bindable assignment + from-view/two-way write-back, `let`, `ref`,
`& behavior` bind hooks. `RenderSession` carries the deferred queues;
`Rendering::flushPending` drains them. `Binding::$scopeFactory` /
`$scopeOverride` let behaviors swap the evaluation scope (e.g. `& state`
reads the store at flush, after `loading` dispatches). Callbacks deferred
after the flush (e.g. `t` writes inside dialogs, which render in the
`activated` AppTask) run immediately — `RenderSession::deferCallback`
checks `flushDone`.

## Request scoping

`handle()` creates a per-request child container; `Request`, `I18N`,
`Store`/`StoreRegistry`, `RouteContext`/`CurrentRoute`,
`ValidationController` (via `newInstanceForScope`), `DialogService`
(transient — dialogs queued during `loading` render at end of `<body>`
in the `activated` AppTask) are request-scoped. `HttpClient` is
transient; `Transport` is a process singleton.
Request-scoped resolvers must reuse the instance an ancestor container
already resolved (walk `getParent()`; the resolver compares
`getResolver(key) !== $this`), and register the shared instance on the
topmost container of the requestor's chain under the resolver's owner —
the request container — so every branch (layout components, routed
pages, viewports) sees one instance; registering only on the requestor
gives sibling branches separate copies. Never register on the resolver's
owner itself: an `instance` registration there merges with the resolver
into an array resolver and re-entering `get` recurses. No request state
in statics: the same `Aurelia` must be safe in long-running workers. Passing a `\Dom\HTMLDocument` to `app()`
snapshots its HTML once — every `handle()` re-parses a pristine
document, never a mutated one.

## Known divergences from Aurelia JS

- Expression evaluation follows PHP rules: PHP truthiness,
  `&&`/`||` return bool, Elvis `a ?: b`, `==`/`===` PHP 8 rules, `+`
  numeric-add/string-concat/array-union, `typeof` = `get_debug_type`,
  `new`/`void` are parse errors, no JS shims or globals — built-in
  value converters replace them (`upper`, `count`, `sort`, `map` ...)
- One-pass render; no observer/reactive loop — bindings evaluate at
  bind/flush only
- DOM events compile but are stripped (`.trigger`, `.delegate`,
  `.dispatch`)
- Templates may only touch declared public members — unknown property
  writes throw `UnknownBindableTarget`
- `promise` TC resolves synchronously; `pending` never materialises
- `#[FromState]` needs `static function` (no `static fn` in attr args)
- `<t>`/i18n attributes must not wrap interpolated children — the `t`
  write sets `textContent` and removes them; put `t` on its own element
- `useEagerLoading` exists but is best-effort; specs exercise lazy
  routing only
- Custom elements are not void HTML — always close them
- Dialogs render as native `<dialog open>` elements at end of `<body>`;
  `DialogService::open()` is synchronous (returns `DialogOpenResult`,
  not a promise)
- `FetchClient` is synchronous on ext-curl; retry delays really sleep

## Verifying the skeleton end to end

```sh
php packages/cli/bin/aurelia new /tmp/demo --local=$PWD
cd /tmp/demo && composer install && vendor/bin/phpunit
vendor/bin/aurelia routes
vendor/bin/aurelia optimize
vendor/bin/aurelia serve --port 8095 &
curl -s http://127.0.0.1:8095/
```

`--local` points the scaffolded app's composer repositories at this
checkout (path repos + `options.versions` for every package — required
because the repo has no git history for version inference).
