# Twig views

Twig is the default view language when `aurelia/twig` is installed. A `Foo.php` with `foo.html.twig` (or `foo.twig`, `Foo.html.twig`) next to it is a `<foo>` element — same conventions as `.html`. `#[CustomElement(template: ..., viewEngine: 'twig')]` marks an inline template as Twig.

## Context

Twig expressions see the component's public properties and methods: `{{ name }}`, `{{ this.total() }}`. Private/protected members are not accessible. `_au` is reserved (internal render context) — don't read or write it.

## Component tags

Hyphenated lowercase tags are components:

```twig
<user-card name="Ada" :user="u" title="Hi {{ who }}" disabled />
```

- `name="Ada"` — static string attribute.
- `:user="u"` — bound attribute; the value is a Twig expression. Kebab attr names map to camelCase bindables (`:user-id` → `userId`).
- `title="Hi {{ who }}"` — literal attribute with `{{ }}` interpolation (`${ }` is `.html` syntax and passes through as text).
- `disabled` — bare attribute → `true`.
- `<user-card />` — self-closing is fine.

Unregistered hyphenated tags pass through as plain markup — typos render as literal HTML, not errors.

```twig
<au-viewport />                          {# routed content #}
<au-compose :component="comp" :model="m" />
```

## Slots

Inside a component tag, `{% block name %}`…`{% endblock %}` is a named slot; the rest is the default slot:

```twig
<page-layout>
  {% block header %}<h1>Title</h1>{% endblock %}
  <p>Body</p>
</page-layout>
```

Slot content is evaluated in the parent's context. Inside the component's template:

```twig
<header>{{ slot('header') }}</header>
<main>{{ slot() }}</main>
{% if has_slot('side') %}<aside>{{ slot('side') }}</aside>{% endif %}
```

## Filters and functions

Every value converter visible from the component's container is a filter (`toView` is called): `{{ name|upper }}`, `{{ items|count }}`, `{{ body|truncate(40) }}`, user converters included. **Twig core filters win name clashes** (`upper`, `title`, `date`, `join`, `sort`, `map`, `default`, …) — an app converter with one of those names is unreachable in Twig.

- `{{ 'home.title'|t }}`, `{{ 'greeting'|t({name: n}) }}`, `|nf`, `|df`, `|rt` — i18n.
- `{{ path('user', {id: u.id}) }}`, `{% if is_active('users') %}` — router links (route id, path, or component class).
- `{{ viewport() }}` / `<au-viewport>` — router outlet.
- `{% for e in errors(form, 'name') %}` — validation messages; `errors()` for all.
- `{{ state() }}`, `{{ state('cart') }}` — store state.

## Lifecycle note

Templates render once, between `attaching` and `attached`. `attached` is called after the template string is produced — view-model mutations there are not visible. Routed pages' `canLoad`/`loading` hooks run before anything renders, so markup above `<au-viewport>` sees the state they set — except pages picked by a viewport `default`, fallback/404 pages, and components whose constructor injects `\Dom\Element`, which run their hooks when their viewport renders.

## Errors

Twig exceptions keep template/line context. Helpers used where `_au` is missing — outside engine-rendered templates and their `{% include %}`s, or inside a Twig `{% macro %}` (macros get no render context) — throw `AUR1609`. A component tag with non-whitespace content inside an `.html`-rendered tag, or a `.html` template projecting into a Twig component, throws a coded `AUR` error. Router redirects and denials from `loading()` pass through as redirect/403 responses.

## The `.html` alternative

Aurelia's template syntax (`${expr}`, `attr.bind`, `if.bind`, `repeat.for`, `t` attribute) stays fully supported: name the file `foo.html` instead. See templates-bindings.md and template-controllers-slots.md. `.html` and Twig views mix — a `.html` component used from a Twig page is just `<its-tag>`; passing non-whitespace content *into* a Twig component *from* an `.html` template is the one unsupported direction.
