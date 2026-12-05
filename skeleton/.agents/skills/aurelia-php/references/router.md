# Router

Register `RouterConfiguration::customize([...])`, declare routes on the root component:

```php
use Aurelia\Router\Route;

#[Route(path: '', routes: [
    ['path' => '', 'component' => HomePage::class, 'title' => 'Home'],
    ['path' => 'users', 'component' => UsersPage::class, 'id' => 'users'],
    ['path' => 'users/:id', 'component' => UserDetailPage::class, 'id' => 'user'],
    ['path' => 'docs/*rest', 'component' => DocsPage::class],   // star param
], fallback: NotFoundPage::class)]
final class MyApp {}
```

Route entry keys: `path`, `component`, `id`, `title`, `redirectTo`, `caseSensitive`, `viewport`, `data`, `routes` (children), `nav`, `fallback`. Class-strings are shorthand for `['component' => X]`; the `#[Route]` attribute on the component supplies path/title/id.

## Viewport and links

```twig
<au-viewport />
<a href="{{ path('users') }}">Users</a>
<a href="{{ path('user', {id: u.id}) }}">{{ u.name }}</a>
<a href="{{ path('/users') }}">Absolute</a>
{% if is_active('users') %}…{% endif %}
```

`path(route, params = {})` accepts a route id, a path, or a component class-string; extra params become the query string. `is_active(route, params = {})` reports whether the instruction is active in the current context. `load`/`active.bind` below are the `.html` equivalents.

```html
<au-viewport></au-viewport>
<a load="users">Users</a>
<a load="route: user; params.bind: {id: u.id}">${u.name}</a>
<a load="/users">Absolute</a>   <a load="../users">Up one context</a>
```

`load` is context-relative: a bare path resolves inside the current routed component's context. `/` prefixes rebase to root, `../` walks up. `route: <id>` finds the route by id (searches ancestor contexts); params matching path params fill the path, the rest become query string.

When the instruction is active the element gets the configured `activeClass` (`RouterOptions`), and `active.bind="prop"` writes the bool back to `prop` (from-view).

## Params and lifecycle

Two hooks are called: `canLoad` then `loading`. They run before anything
renders — all `canLoad` calls top-down across the matched tree, then all
`loading` calls top-down — so a page's `loading()` can set state that
markup above `<au-viewport>` sees. The routed component's remaining
lifecycle then runs at render: `hydrating` → `hydrated` → `created` →
`binding` → `bound` → `attaching` → render → `attached`. Exceptions:
pages picked by a viewport `default`, fallback/404 pages, and components
whose constructor injects `\Dom\Element` run all hooks at render time,
when their viewport renders.

Signature:

```php
public function canLoad(array $params, RouteNode $next, ?RouteNode $current): bool|string
{
    if (!isset($params['id'])) {
        return 'users';        // redirect
    }
    return true;
}

public function loading(array $params, RouteNode $next, ?RouteNode $current): void
{
    $this->user = $this->users->find((int) $params['id']);
}
```

`$params` merges path params with query params. `$current` is always
`null` — a request renders a single tree. Returning `false` from
`canLoad` denies the navigation; returning a path string redirects.
Inject `Request` through the constructor for query/post data.

`RouteContext`, `CurrentRoute` (path, params, query, route config) and
`NavigationModel` are injectable inside routed components.

## Titles and fallback

`title` on each route entry; `buildTitle` on `RouterConfiguration::customize` composes the document title from the matched `RouteTree` (`$tree->getTitle(' | ')`).

`fallback:` renders when nothing matches and the response is 404. `CurrentRoute->path` holds the unmatched path.
