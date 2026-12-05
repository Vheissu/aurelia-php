# Templates and bindings

This is the `.html` view language (Aurelia template syntax). Twig is the default view language — see twig.md. A component picks its syntax by file extension: `foo.twig`/`foo.html.twig` → Twig, `foo.html` → this syntax.

## Text

```html
<p>${firstName} ${lastName}</p>
<p>${price | number:2}</p>
```

## Commands

```html
<a href.bind="url">link</a>
<input value.bind="name">
<p if.bind="ready"></p>
```

Commands: `.bind` (default attribute binding), `.one-time`, `.to-view`. Event commands (`.trigger`, `.delegate`, `.capture`) compile but are stripped in output — there is no client runtime. `.class`, `.style`, `.attr` suffixes target those properties.

## Expression rules (PHP, not JS)

- Truthiness is PHP: `''`, `'0'`, `0`, `0.0`, `[]`, `null` are falsy.
- `&&`, `||`, `?:` (Elvis) and `??` all exist; `&&`/`||` return `bool`.
- `+` adds numbers, concatenates strings, unions arrays: `'a' + 1` → `'a1'`.
- `==`/`===`, `<`/`<=`/`>`/`>=`, ternary, `!`, unary `-`, `typeof`, `in`, `instanceof`, `a.b` and `a[b]` access, `?.`, calls, template literals, arrows `x => x + 1`.
- `new` and `void` are parse errors.
- Missing property/method reads as `null`; non-public member access throws.
- No JS globals or methods. `x.length` on strings/arrays and method calls on scalars/arrays throw errors pointing at value converters (`| count`, `| upper`, `| map`, …). `Math.*`/`JSON.*` are plain scope lookups that evaluate to `null` and render empty.
- `1 / 0` surfaces `DivisionByZeroError`.

Stringification: `true` → `'1'`, `false`/`null` → `''`, backed enum → its value, unit enum → its name, `Stringable` → `__toString`. Arrays and non-stringable objects throw — convert them first.

## Value converters

```html
${name | upper}   ${items | count}   ${price | number:2}
${items | filter:(v => v > 0) | map:(v => v.name) | join:', '}
```

Built in: `upper lower ucfirst title trim count json number date join split slice first last keys values reverse sort filter map default truncate abs round floor ceil min max sum` (+ `sanitize`).

Write your own: `final class FooValueConverter { public function toView(mixed $v, mixed ...$args): mixed }`.

## Binding behaviors

```html
<input value.bind="name & validate">
```

`& t`, `& nf`, `& df`, `& rt` (i18n), `& state`, `& validate` ship with their packages.
