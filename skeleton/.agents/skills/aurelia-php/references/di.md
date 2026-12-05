# Dependency injection

## The container

`$au->container()` (or `->container` on `Aurelia\RuntimeHtml\Aurelia`) is the root. Every `handle()` call creates a per-request child container — request state never leaks between requests.

```php
$container->get(Foo::class);           // resolve
$container->has(Foo::class);           // check
$child = $container->createChild();    // scoped container
```

## Registration

```php
$au->register(
    MyService::class,                        // class → auto-wired
    Registration::singleton(Cache::class),   // one instance
    Registration::instance(Config::class, $config),
    Registration::callback(Pdo::class, fn($c) => new Pdo(...)),
);
```

Resolvers: `Registration::singleton|transient|instance|callback|cachedCallback|aliasTo|defer`. `aliasTo($realKey, $aliasKey)` registers `$aliasKey` resolving to `$realKey`.

## Constructor injection

```php
final class UserService
{
    public function __construct(private UserRepository $repo) {}
}
```

Type-hinted parameters are resolved automatically. Scalar parameters need a resolver or a default value.

## Lifecycle hooks for registration

`AppTask::hydrating(...)`, `AppTask::activating(...)` run per request around render:

```php
$au->register(AppTask::creating(static function (Container $c) {
    // runs inside the request container
}));
```
