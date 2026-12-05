# State

```php
$au->register(StateDefaultConfiguration::init(
    ['cartCount' => 0],
    static function (array $state, mixed $action): array {
        if ($action === 'add') { $state['cartCount']++; }
        return $state;
    },
));
```

The `Store` is request-scoped and the initial state is deep-copied per request — dispatches never leak between `handle()` calls.

Named stores: `->initStore('session', $initial, $handler)`; resolve via `StoreRegistry`.

## Reading state in templates

```twig
<b>{{ state().cartCount }}</b>      {# default store's state #}
<b>{{ state('session').user }}</b>  {# named store #}
```

`state()` reads at render time, and routed pages' `loading()` runs before anything renders — a dispatch there is visible in the whole page (see router.md for the exceptions). In `.html` views `& state` is a live binding instead:

```html
<b>${cartCount & state}</b>            <!-- whole state as scope -->
<b>${items & state:'session'}</b>      <!-- named store -->
<input value.state="form.name">        <!-- bind a property into state scope -->
```

`& state` overlays the store's state on the binding scope; the component stays reachable via `$parent`.

## Dispatching

```php
$store = $container->get(Store::class);
$store->dispatch('add');
$store->dispatch(['type' => 'add', 'qty' => 2]);   // one mixed action value
```

In markup, `click.dispatch="'add'"` compiles but is stripped — SSR has no DOM events.

## FromState

```php
use Aurelia\State\FromState;

final class CartPage
{
    #[FromState(static function (array $s) { return $s['cartCount']; })]
    public int $count = 0;
}
```

Attribute args must be `static function () {}` closures — `static fn` arrows are not allowed in constant expressions. Optional second arg picks a named store.
