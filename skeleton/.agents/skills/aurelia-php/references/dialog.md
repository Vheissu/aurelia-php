# Dialog

```php
$au->register(DialogConfiguration::customize(function (DialogGlobalSettings $o) {
    $o->options['keyboard'] = false;   // merged under every open() call
}));
```

`$au->register(DialogConfiguration::class)` works too — `customize()` is optional. Global options default to `['modal' => true]`; the standard renderer also understands `closedby`, `lock`, `keyboard`, `overlayClass`, `overlayStyle`.

## Opening

```php
use Aurelia\Dialog\DialogService;

final class UserDetailPage
{
    public function __construct(Request $request, DialogService $dialogs)
    {
        if (isset($request->query['confirm'])) {
            $dialogs->open([
                'component' => ConfirmDelete::class,
                'model' => ['id' => 2],
            ]);
        }
    }
}
```

`open()` takes one settings array:

- `component` — class-string or object of the dialog component (custom element)
- `model` — passed to `activate($model)` and exposed on the controller
- `template` — inline template instead of a component's own
- `host` — element or selector to render into (default: end of `<body>`)
- `options`, `renderer`, `container`, `rejectOnCancel` — advanced

It returns a `DialogOpenResult` immediately — dialogs are queued synchronously and materialized into `<dialog open>` elements by the `activated` AppTask, so a dialog opened in `loading()` or a constructor renders in the same response.

`DialogOpenResult`: `opened` (false if `canActivate` failed or `ok()` was called during `activate`), `wasCancelled`, `status`, `value`, `controller`.

## Dialog component

```php
#[CustomElement(template: '<form method="dialog"><p>Delete user {{ model.id }}?</p><button>Delete</button></form>', viewEngine: 'twig')]
final class ConfirmDelete
{
    public mixed $model = null;

    public function __construct(public readonly DialogController $controller) {}

    public function activate(mixed $model): void
    {
        $this->model = $model;
    }

    public function canActivate(mixed $model): bool
    {
        return $model['id'] !== 0;   // false → nothing renders
    }
}
```

`DialogController` is injectable: `settings`, `model`, `ok($value)`, `cancel($value)`, `error($value)`. `canActivate` returning false or `ok()`/`cancel()` during `activate()` suppresses the render.

## Multiple dialogs

Dialogs stack in open order at the end of `<body>` as `<dialog open>` elements. `DialogService::controllers()` lists open controllers, `closeAll()` closes them, `createChild($baseSettings)` gives a service with defaults.

## SSR notes

- There is no promise — `open()` is synchronous; result objects replace the TS `whenClosed` promise.
- `DialogService` is request-scoped; constructor injection in routed pages and the render task share the same instance.
