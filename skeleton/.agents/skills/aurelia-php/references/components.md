# Components

## Conventions

A plain class is a component when its template sits next to it. No attribute needed.

```
src/Components/UserCard.php    src/Components/user-card.html.twig
```

`user-card.twig`, `UserCard.html.twig` and `UserCard.twig` match too. A `.html` file instead makes it an Aurelia-syntax view (templates-bindings.md); don't give one class both `.html` and `.twig` templates.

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

```twig
<user-card :name="user.name"></user-card>   <!-- :attr = bound expression -->
```

In `.html` views: `<user-card name.bind="user.name"></user-card>`.

## Attributes when conventions are not enough

```php
use Aurelia\RuntimeHtml\CustomElement;

#[CustomElement(name: 'card', template: '<b>${name}</b>', containerless: true)]
final class Card {}
```

`#[CustomElement]` options: `name`, `template`, `templateFile`, `containerless`, `bindables`, `aliases`, `capture`, `shadowOptions`, `processContent`, `dependencies`, `viewEngine` (`'twig'` marks an inline template as Twig).

## Lifecycle

Methods on the VM are called if present, in order:

`hydrating` → `hydrated` → `created` → `binding` → `bound` → `attaching` → `attached`

Routed components also get `canLoad`/`loading` (see router.md).

`hydrating`, `hydrated`, `created` and `attached` receive the owning `Controller`; `binding`, `bound` and `attaching` also receive the parent controller (nullable). For `Request`, `CurrentRoute` or services, use constructor injection or `loading`.
