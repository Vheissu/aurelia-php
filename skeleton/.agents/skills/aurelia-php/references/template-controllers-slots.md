# Template controllers and slots

`.html` view language — Twig is the default (see twig.md). In Twig use `{% if %}`, `{% for %}`, `{% set %}` and `{% block %}` for slots instead of these attributes.

## if / else

```html
<p if.bind="loggedIn">Welcome back</p>
<p else>Sign in</p>
<div if.bind="a">A</div><div else if.bind="b">B</div><div else>C</div>
```

## repeat

```html
<li repeat.for="u of users">${u.name} (${$index} of ${$length})</li>
<li repeat.for="[id, u] of usersById">${id}: ${u.name}</li>
```

Iterates lists, keyed iterables/Traversables (`item of x` → values), `0..n-1` for ints.
Contextuals: `$index $first $last $even $odd $middle $length $key $previous`.

## switch

```html
<div switch.bind="tab">
  <p case="home">Home tab</p>
  <p case="about">About tab</p>
  <p default-case>Other</p>
</div>
```

## with

```html
<div with.bind="user">${name} ${email}</div>
```

## promise

`then`/`catch` target names write into a fresh child scope, not the VM:

```html
<div promise.bind="result">
  <p pending>Loading…</p>
  <p then="data">${data.title}</p>
  <p catch="err">Failed: ${err}</p>
</div>
```

A non-promise value renders `then`; a `Throwable` renders `catch` (with `err.message`). A promise-like object exposing `wait()` is awaited synchronously at render, so `pending` never materialises. `promise.bind` needs a real element host — it can't sit on the surrogate root `<template>`.

## au-slot

```php
final class PageLayout {}
```

```html
<!-- page-layout.html -->
<header><au-slot name="header"></au-slot></header>
<main><au-slot></au-slot></main>
```

```html
<page-layout>
  <h1 au-slot="header">Title</h1>
  <p>Body</p>
</page-layout>
```

`<au-slot name="h" expose.bind="vm">` exposes a value as `$host` inside the projected content (`${$host.title}`); without `expose`, `$host` is the owning component.

## au-compose

```html
<au-compose component.bind="componentClass" model.bind="model"></au-compose>
<au-compose template.bind="templateString"></au-compose>
```
