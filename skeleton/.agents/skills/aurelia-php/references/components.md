# Components

## Conventions

A plain class is a component when its template sits next to it. No attribute needed.

```
src/Components/UserCard.php    src/Components/user-card.html
```

`UserCard` renders as `<user-card>`; `MyApp` as `<my-app>`. The kebab-case name comes from the class name.

Suffixes mark other resource kinds (also without attributes):

- `*CustomAttribute` — `RedifyCustomAttribute` → `redify`
- `*TemplateController` — `GatedTemplateController` → `gated`
- `*ValueConverter` — `ShoutValueConverter` → `shout`
- `*BindingBehavior` — `DebounceBindingBehavior` → `debounce`
- `*CustomElement` — explicit element without an adjacent template

A standalone `.html` file is an HTML-only element: `hello-el.html` → `<hello-el>`.

## Bindables

Only properties marked `#[Bindable]` bind from markup:

```php
use Aurelia\RuntimeHtml\Bindable;

final class UserCard
{
    #[Bindable]
    public string $name = '';
}
```

```html
<user-card name.bind="user.name"></user-card>
```

## Attributes when conventions are not enough

```php
use Aurelia\RuntimeHtml\CustomElement;

#[CustomElement(name: 'card', template: '<b>${name}</b>', containerless: true)]
final class Card {}
```

`#[CustomElement]` options: `name`, `template`, `templateFile`, `containerless`, `bindables`, `aliases`, `capture`, `shadowOptions`, `processContent`, `dependencies`.

## Lifecycle

Methods on the VM are called if present, in order:

`hydrating` → `hydrated` → `created` → `binding` → `bound` → `attaching` → `attached`

Routed components also get `canLoad`/`loading` (see router.md).

`hydrating`, `hydrated`, `created` and `attached` receive the owning `Controller`; `binding`, `bound` and `attaching` also receive the parent controller (nullable). For `Request`, `CurrentRoute` or services, use constructor injection or `loading`.
