---
name: aurelia-php
description: Build and change Aurelia PHP apps - components (a PHP class plus a matching .html template), templates and bindings under PHP expression rules, value converters, routing, validation, i18n, state, DI and tests. Use when adding or editing components, templates, routes, forms or tests in a project that depends on aurelia/aurelia.
---

# Aurelia PHP

Aurelia PHP is Aurelia 2 reimagined in PHP. Templates use Aurelia syntax, components follow Aurelia conventions, and
every request is rendered to HTML on the server. There is no client runtime.

## Layout

```
aurelia.php            boots the app (front controller, CLI and tests all use it)
index.html             document shell; the root component renders into <my-app>
public/index.php       front controller
src/MyApp.php          root component + top-level routes (#[Route])
src/my-app.html        its template
src/Pages/             routed components
src/Components/        reusable elements
src/ValueConverters/   *ValueConverter classes
tests/                 PHPUnit (Fixture for one template, $au->handle() for full requests)
```

Components are found by scanning `src/` (`$au->discover()` in `aurelia.php`). `UserCard.php` next to
`user-card.html` is the `<user-card>` element. No attribute needed.

## Workflow

1. Generate files with the CLI instead of writing boilerplate:
   `vendor/bin/aurelia make:component UserCard`, `make:page Contact --route=contact`, `make:value-converter`,
   `make:attribute`, `make:template-controller`, `make:binding-behavior`.
2. Routes are never wired automatically. Add new pages to the parent's `#[Route(routes: [...])]`, then check them
   with `vendor/bin/aurelia routes`.
3. Load data in the routed component's `loading(array $params, RouteNode $next, ?RouteNode $current)` hook, or in
   `binding()` for other components. Put services in the constructor; they are autowired.
4. Write or update a test for every change (see references/testing.md).
5. Verify: run `composer test`; then `composer serve` and curl the pages you touched. Check the status code and the
   HTML.

## Rules that differ from Aurelia JS

- Expressions follow PHP rules, not JavaScript. `[]`, `'0'`, `''`, `0` and `null` are falsy. `&&`/`||` return
  bool, so use `??` or `?:` for defaults. `===` is strict, so `1 === 1.0` is false.
- Strings and arrays have no methods. `x.length`, `x.toUpperCase()` and `items.map(...)` throw. There are no JS
  globals either: `Math.round(x)` quietly evaluates to null. Use value converters instead: `${items | count}`, `${name | upper}`, `${items | map:(i => i.name) | join:', '}`.
- `true` renders as `1` and `false` as nothing; arrays throw when rendered as text. Convert values first
  (`| json`, `| join`, a ternary).
- Templates can only reach public properties and methods. Private or protected access throws.
- Only properties marked `#[Bindable]` can be set from markup.
- Event bindings (`click.trigger`, `@click`) compile but render nothing. Interactivity means forms and links: read
  posted values from the injected `Request` (`$request->post`), validate, and re-render. Redirect after a
  successful POST.
- No request state in static properties. Each request gets its own child container, and the app may run in a
  long-lived worker.
- Close custom elements: `<user-card></user-card>`. HTML5 has no self-closing custom elements.
- A template controller (`if`, `repeat.for`, `switch`) can't sit on a template's root `<template>`. Wrap it in a
  real element.
- `load` links are relative to the current routed component. Use `load="/path"` from the root, `../path` to go up
  one level, or `route: id; params.bind: {...}`.
- In `#[FromState(...)]`, pass a full `static function ($state) { ... }`. Arrow functions are not allowed in PHP
  attribute arguments.

## References

Read only the one you need:

- references/components.md: conventions, bindables, attributes, lifecycle
- references/templates-bindings.md: binding commands, expression rules, built-in value converters
- references/template-controllers-slots.md: if/else, repeat, switch, with, promise, au-slot, au-compose, let
- references/di.md: container, registrations, injection, AppTask
- references/router.md: routes, viewports, load/href, params, hooks, titles, fallback
- references/validation.md: rules, ValidationController, `& validate`, validation-errors
- references/i18n.md: `t` attribute, t/nf/df/rt converters, locale negotiation
- references/state.md: Store, `.state`, `& state`, FromState
- references/dialog.md: DialogService
- references/http-client.md: HttpClient
- references/testing.md: Fixture and request-level tests
- references/cli.md: every CLI command
