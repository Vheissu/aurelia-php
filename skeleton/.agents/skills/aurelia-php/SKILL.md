---
name: aurelia-php
description: Build and change Aurelia PHP apps - components (a PHP class plus a matching Twig template), Twig views with component tags and slots, value converters, routing, validation, i18n, state, DI and tests. Use when adding or editing components, templates, routes, forms or tests in a project that depends on aurelia/aurelia.
---

# Aurelia PHP

Aurelia PHP is Aurelia 2 reimagined in PHP. Components follow Aurelia conventions, views are Twig templates by
default, and every request is rendered to HTML on the server. There is no client runtime.

## Layout

```
aurelia.php              boots the app (front controller, CLI and tests all use it)
index.html               document shell; the root component renders into <my-app>
public/index.php         front controller
src/MyApp.php            root component + top-level routes (#[Route])
src/my-app.html.twig     its view
src/Pages/               routed components
src/Components/          reusable elements
src/ValueConverters/     *ValueConverter classes (Twig filters)
tests/                   PHPUnit (Fixture::twig for one template, $au->handle() for full requests)
```

Components are found by scanning `src/` (`$au->discover()` in `aurelia.php`). `UserCard.php` next to
`user-card.html.twig` is the `<user-card>` element. No attribute needed. A standalone hyphenated template such as
`page-header.html.twig` is a template-only element; files starting with `_` are plain partials for
`{% include %}`.

## Workflow

1. Generate files with the CLI instead of writing boilerplate:
   `vendor/bin/aurelia make:component UserCard`, `make:page Contact --route=contact`, `make:value-converter`.
2. Routes are never wired automatically. Add new pages to the parent's `#[Route(routes: [...])]`, then check them
   with `vendor/bin/aurelia routes`.
3. Load data in the routed component's `loading(array $params, RouteNode $next, ?RouteNode $current)` hook, or in
   `binding()` for other components. Put services in the constructor; they are autowired.
4. Write or update a test for every change (see references/testing.md).
5. Verify: run `composer test`; then `composer serve` and curl the pages you touched. Check the status code and the
   HTML.

## Twig views

- The view sees the component's public properties (`{{ users }}`) and `this` for methods (`{{ this.total() }}`).
  Private and protected members are out of reach. `_au` is reserved.
- Use other components as tags: `<user-card :user="u" title="Hi {{ name }}" />`. `:attr` takes a Twig expression,
  a plain attribute is a string, a bare attribute is `true`. Kebab attributes map to camelCase `#[Bindable]`s;
  anything else lands on the host tag. Unregistered hyphenated tags pass through as plain HTML, so check spelling.
- Content inside a component tag is its default slot; `{% block name %}` inside the tag fills a named slot. In the
  component's own view, render them with `{{ slot() }}`, `{{ slot('name') }}` or `<au-slot name="x">fallback</au-slot>`.
- Routed content goes in `<au-viewport />`. Links: `href="{{ path('user', {id: u.id}) }}"`,
  `{% if is_active('users') %}`.
- Value converters are filters (`{{ items|count }}`, `{{ bio|truncate(40) }}`), but Twig's own filters win a name
  clash (`upper`, `date`, `sort`, `default`, ...). Translations: `{{ 'home.title'|t }}`. Validation messages:
  `errors(form, 'email')`. Store state: `state()`.
- The view renders once, after `attaching`, so changes made in `attached` don't show. Routed pages' `canLoad` and
  `loading` run before anything renders, so the layout around `<au-viewport />` sees what they change. Pages picked
  by a viewport `default` or a fallback, and components that inject `\Dom\Element`, run those hooks when their
  viewport renders instead.
- Component tags and helpers don't work inside Twig macros. Use `{% include %}` or a component instead.

## Rules that differ from Aurelia JS

- There are no event bindings and no client-side updates. Interactivity means forms and links: read posted values
  from the injected `Request` (`$request->post`), validate, and re-render. Redirect after a successful POST.
- No request state in static properties. Each request gets its own child container, and the app may run in a
  long-lived worker.
- Only properties marked `#[Bindable]` can be set from markup.
- In `#[FromState(...)]`, pass a full `static function ($state) { ... }`. Arrow functions are not allowed in PHP
  attribute arguments.

## The `.html` alternative

A component whose template is `user-card.html` uses Aurelia's own syntax (`${expr}`, `value.bind`, `if.bind`,
`repeat.for`), with PHP expression rules. Use it only when the project already does, or when asked;
`make:component --html` generates one. The two kinds mix: Twig views can use `.html` components as tags, and
`.html` views can use Twig components, but can't pass content into them. Read references/templates-bindings.md
and references/template-controllers-slots.md before editing `.html` views.

## References

Read only the one you need:

- references/twig.md: view context, component tags, slots, filters and helpers, lifecycle
- references/components.md: conventions, bindables, attributes, lifecycle
- references/di.md: container, registrations, injection, AppTask
- references/router.md: routes, viewports, links, params, hooks, titles, fallback
- references/validation.md: rules, ValidationController, showing errors
- references/i18n.md: translations, t/nf/df/rt, locale negotiation
- references/state.md: Store, state(), FromState
- references/dialog.md: DialogService
- references/http-client.md: HttpClient
- references/testing.md: Fixture and request-level tests
- references/cli.md: every CLI command
- references/templates-bindings.md, references/template-controllers-slots.md: `.html` view syntax
