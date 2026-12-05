# HTTP client

```php
$au->register(FetchClientConfiguration::customize(function (HttpClientConfiguration $c) {
    $c->useStandardConfiguration()
      ->withBaseUrl('https://api.example.com')
      ->withDefaults(['headers' => ['Accept' => 'application/json']]);
}));
```

Requires ext-curl. `FetchClientConfiguration::customize()` registers `HttpClient` with the default `CurlTransport`.

## Usage

```php
use Aurelia\FetchClient\HttpClient;

final class UsersPage
{
    public array $users = [];

    public function __construct(HttpClient $http)
    {
        $this->users = $http->get('/users')->json();
    }
}
```

- `fetch($input, $init)` — `$input` is a URL string or `Aurelia\FetchClient\Request`; `$init` keys: `method`, `headers`, `body`, `options` (transport options)
- `get/post/put/patch/delete` — `post($url, $body)` JSON-encodes array/object bodies and sets `Content-Type: application/json` if absent
- `Response`: `status`, `ok`, `headers`, `url`, `header($name)`, `text()`, `json()`
- `HttpClient::json($body)` — static helper that JSON-encodes a body string

Everything is synchronous — a `get()` blocks for the real HTTP round-trip during `handle()`.

## Configuration

`HttpClientConfiguration` (mutable, fluent):

- `withBaseUrl($url)` — prepended to relative inputs
- `withDefaults($array)` — merged into every request init
- `withInterceptor($object)` — see below
- `useStandardConfiguration()` — `credentials: same-origin` default + `rejectErrorResponses`
- `rejectErrorResponses()` — non-2xx responses throw `FetchClientException` carrying `$e->response`
- `withRetry([...])`, `withCache([...])` — bundled interceptors

`$client->configure(...)` reconfigures a resolved client; `new HttpClient()` gives an unconfigured one.

## Interceptors

Duck-typed, run in four phases: `request`, `requestError`, `response`, `responseError`.

```php
final class AuthInterceptor
{
    public function request(Request $request): Request
    {
        $request->setHeader('Authorization', 'Bearer ' . $this->token);
        return $request;
    }

    public function responseError(\Throwable $e, Request $request, HttpClient $http): Response
    {
        return $http->fetch($request);   // retry the whole chain
    }
}
```

Return the (possibly new) Request/Response to continue, or a `Response` from `request()` to short-circuit. `Request::setHeader` mutates; `clone()` a request instead of mutating if you need the original.

`RetryInterceptor`: `['maxRetries' => 3, 'interval' => 1000, 'strategy' => RetryStrategy::Fixed]` — strategy is a `RetryStrategy` enum (`Fixed`, `Incremental`, `Exponential`, `Random`) or a `\Closure(int $counter): int` returning ms. Delays are real (`usleep`) — retries block the request. Only idempotent methods retry unless `doRetry` overrides.

`CacheInterceptor`: `['methods' => ['GET','HEAD'], 'ttl' => 300]` — in-memory, per-process; `ttl` seconds, null caches forever. `clear()` empties it.

## Scoping

`Transport` is a process singleton; `HttpClient` resolves transient per call site — request-level state never leaks between `handle()` calls. Interceptor objects are shared — keep per-request data on the `Request`.

## Testing

```php
$au->register(FetchClientConfiguration::customize(function (HttpClientConfiguration $c) { /* ... */ }));
Registration::instance(Transport::class, new FakeTransport())->register($container);
```

Implement the `Transport` interface (`send(Request): Response`) to stub the network — never hit the real network in tests.
