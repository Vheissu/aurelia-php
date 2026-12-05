# Validation

Packages: `aurelia/validation` (rules + controller), `aurelia/validation-html` (template integration).

```php
$au->register(ValidationHtmlConfiguration::class);
```

## Rules

```php
use Aurelia\Validation\ValidationRules;

$rules = (new ValidationRules())
    ->on($model)
    ->ensure('name')->required()->minLength(2)
    ->ensure('email')->required()->email()
    ->ensure('age')->range(0, 120);
```

Fluent constraints: `required email minLength maxLength min max range between equals matches satisfies satisfiesRule satisfiesState minItems maxItems`. Modifiers: `when(closure)`, `withMessage($template)`, `withMessageKey($key)`, `displayName($name)`, `tag($name)`, `then()` for chained rules on one property. Object-level: `ensureObject()`, `ensureGroup($props, $closure)`, `off()` to detach.

Message templates interpolate `$rule` fields: `'${$displayName} must be at least ${$rule.length} characters'`.

## Validating in a component

```php
use Aurelia\Kernel\Inject;
use Aurelia\Kernel\Resolver\NewInstanceForScope;
use Aurelia\ValidationHtml\ValidationController;

public function __construct(
    #[Inject(new NewInstanceForScope(ValidationController::class))]
    private readonly ?ValidationController $controller = null,
) {}
```

`ValidationController` lives in `aurelia/validation-html`. `NewInstanceForScope` gives the component its own controller registered in its container — `& validate` bindings below it find that instance. `addObject($form)` + `validate()` runs the rules attached to that object.

## Template

In Twig views there are no `& validate` bindings or `validation-errors` — validate the object in `loading()` (`addObject($form)` + `validate()`) and read messages with `errors()`:

```twig
<input name="name" value="{{ form.name }}">
{% for e in errors(form, 'name') %}<span class="err">{{ e }}</span>{% endfor %}
```

`errors()` returns every current failure's message; `errors(object)` and `errors(object, 'property')` filter. The `.html` equivalents:

```html
<div validation-errors.from-view="nameErrors">
  <input name="name" value.bind="form.name & validate">
  <span class="err" repeat.for="e of nameErrors">${e.result.message}</span>
</div>
<validation-container></validation-container>
```

`& validate` registers the binding with the nearest scoped controller at bind time. `validation-errors` scans the `& validate` bindings inside its host element and writes the matching failed results back through `errors` — always `from-view` to a property you then loop over. `<validation-container>` renders all current results.

## Localized messages

`aurelia/validation-i18n` translates rule messages and display names through `aurelia/i18n`. Register it INSTEAD of `ValidationHtmlConfiguration` (it registers validation + html itself):

```php
use Aurelia\ValidationI18n\ValidationI18nConfiguration;
use Aurelia\ValidationI18n\ValidationI18nCustomizationOptions;

$au->register(ValidationI18nConfiguration::customize(function (ValidationI18nCustomizationOptions $o) {
    $o->defaultNamespace = 'errorMessages';       // optional: keys live in this ns
    $o->defaultKeyPrefix = 'validation';          // optional: prefix for every key
}));
```

Lookup order per rule: `withMessage`/`withMessageKey` registration → the rule's message key (the alias name, e.g. `required`) translated via `ns:prefix.key` → the default English template (itself passed through `tr`, so an untranslated key renders English). Display names translate the property name the same way — a resource entry `'name' => 'Nom'` localizes `${$displayName}`.

Rules must be built through DI for localization — resolve `ValidationRules` from the container (`$container->get(ValidationRules::class)`). `new ValidationRules()` uses the stock English provider, as does an app that never registers `ValidationI18nConfiguration`.
