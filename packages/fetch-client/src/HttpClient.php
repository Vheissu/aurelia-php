<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



/**
 * A fetch-style HTTP client: `fetch()` builds a Request, runs request
 * interceptors, sends through the `Transport`, then runs response
 * interceptors. Synchronous — there is no promise on the server.
 *
 * Interceptors are duck-typed objects; each may define `request`,
 * `requestError`, `response`, `responseError` (see HttpClientConfiguration).
 */
final class HttpClient
{
    public string $baseUrl = '';

    /** @var array<string, mixed> */
    public array $defaults = [];

    /** @var list<object> */
    private array $interceptors = [];

    public bool $isRequesting = false;
    private int $activeRequestCount = 0;

    public function __construct(
        private readonly Transport $transport = new CurlTransport(),
    ) {
    }

    /** @return list<object> */
    public function interceptors(): array
    {
        return $this->interceptors;
    }

    /**
     * @param array<string, mixed>|HttpClientConfiguration|callable(HttpClientConfiguration): (mixed) $config
     */
    public function configure(array|callable|HttpClientConfiguration $config): static
    {
        if (is_array($config)) {
            $normalized = new HttpClientConfiguration();
            $normalized->defaults = $config;
        } elseif ($config instanceof HttpClientConfiguration) {
            $normalized = $config;
        } else {
            $normalized = new HttpClientConfiguration();
            $normalized->baseUrl = $this->baseUrl;
            $normalized->defaults = $this->defaults;
            $normalized->interceptors = $this->interceptors;
            $result = $config($normalized);
            if ($result !== null) {
                if ($result instanceof HttpClientConfiguration) {
                    $normalized = $result;
                } else {
                    throw FetchClientException::create(FetchError::InvalidConfigReturn, get_debug_type($result));
                }
            }
        }

        $retryCount = count(array_filter($normalized->interceptors, fn (object $i) => $i instanceof RetryInterceptor));
        if ($retryCount > 1) {
            throw FetchClientException::create(FetchError::MoreThanOneRetryInterceptor);
        }
        $retryIndex = null;
        foreach ($normalized->interceptors as $i => $interceptor) {
            if ($interceptor instanceof RetryInterceptor) {
                $retryIndex = $i;
            }
        }
        if ($retryIndex !== null && $retryIndex !== count($normalized->interceptors) - 1) {
            throw FetchClientException::create(FetchError::RetryInterceptorNotLast);
        }

        $this->baseUrl = $normalized->baseUrl;
        $this->defaults = $normalized->defaults;
        $this->interceptors = $normalized->interceptors;
        return $this;
    }

    /**
     * Sends a request and returns the response.
     *
     * @param array<string, mixed> $init Request init: `method`, `headers`, `body`, `options`.
     *        An array/object body is JSON-encoded and sent as `application/json`.
     */
    public function fetch(Request|string $input, array $init = []): Response
    {
        $this->trackStart();
        try {
            $request = $this->buildRequest($input, $init);
            $result = $this->processRequest($request);

            if ($result instanceof Response) {
                $response = $result;
            } elseif ($result instanceof Request) {
                $request = $result;
                $response = $this->send($request);
            } else {
                throw FetchClientException::create(FetchError::InvalidRequestFromInterceptor, get_debug_type($result));
            }

            $result = $this->processResponse($response, $request);
            if ($result instanceof Request) {
                return $this->fetch($result);
            }
            return $result;
        } finally {
            $this->trackEnd();
        }
    }

    /**
     * Merge header maps case-insensitively: an init header matching a
     * default header under a different case replaces the old key, so
     * duplicate Content-Type/content-type headers are never sent.
     *
     * @param array<string, string> $defaults
     * @param array<string, string> $init
     * @return array<string, string>
     */
    private static function mergeHeaders(array $defaults, array $init): array
    {
        $headers = $defaults;
        foreach ($init as $name => $value) {
            foreach ($headers as $existing => $_) {
                if ($existing !== $name && strcasecmp((string) $existing, (string) $name) === 0) {
                    unset($headers[$existing]);
                }
            }
            $headers[$name] = $value;
        }
        return $headers;
    }

    /** @param array<string, mixed> $init */
    public function buildRequest(Request|string $input, array $init): Request
    {
        $defaults = $this->defaults;
        if ($input instanceof Request) {
            return $input;
        }

        $body = $init['body'] ?? $defaults['body'] ?? null;
        $request = new Request(
            method: strtoupper((string) ($init['method'] ?? $defaults['method'] ?? 'GET')),
            url: $this->requestUrl($input),
            headers: self::mergeHeaders((array) ($defaults['headers'] ?? []), (array) ($init['headers'] ?? [])),
            body: '',
            options: (array) ($init['options'] ?? $defaults['options'] ?? []),
        );

        if ($body !== null) {
            if (is_array($body) || is_object($body)) {
                $request->body = json_encode($body, \JSON_THROW_ON_ERROR);
                if ($request->header('Content-Type') === null) {
                    $request->setHeader('Content-Type', 'application/json');
                }
            } else {
                $request->body = (string) $body;
            }
        }
        return $request;
    }

    /** @param array<string, mixed> $init */
    public function get(Request|string $input, array $init = []): Response
    {
        $init['method'] = 'GET';
        return $this->fetch($input, $init);
    }

    /**
     * @param array<string, mixed>|string|object|null $body
     * @param array<string, mixed> $init
     */
    public function post(Request|string $input, mixed $body = null, array $init = []): Response
    {
        return $this->callFetch($input, $body, $init, 'POST');
    }

    /** @param array<string, mixed> $init */
    public function put(Request|string $input, mixed $body = null, array $init = []): Response
    {
        return $this->callFetch($input, $body, $init, 'PUT');
    }

    /** @param array<string, mixed> $init */
    public function patch(Request|string $input, mixed $body = null, array $init = []): Response
    {
        return $this->callFetch($input, $body, $init, 'PATCH');
    }

    /** @param array<string, mixed> $init */
    public function delete(Request|string $input, mixed $body = null, array $init = []): Response
    {
        return $this->callFetch($input, $body, $init, 'DELETE');
    }

    /**
     * Serialize a value to a JSON string for request bodies.
     */
    public static function json(mixed $body = []): string
    {
        return json_encode($body, \JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $init */
    private function callFetch(Request|string $input, mixed $body, array $init, string $method): Response
    {
        if ($body !== null) {
            $init['body'] = $body;
        }
        $init['method'] = $method;
        return $this->fetch($input, $init);
    }

    private function requestUrl(string $input): string
    {
        if ($this->baseUrl === '' || preg_match('#^https?://#i', $input) === 1) {
            return $input;
        }
        return rtrim($this->baseUrl, '/') . '/' . ltrim($input, '/');
    }

    /** @throws \Throwable */
    private function processRequest(Request $request): Request|Response
    {
        $result = $request;
        foreach ($this->interceptors as $interceptor) {
            try {
                if ($result instanceof Response) {
                    break;
                }
                if (method_exists($interceptor, 'request')) {
                    $result = $interceptor->request($result);
                }
            } catch (\Throwable $e) {
                $result = $this->runRequestError($interceptor, $e, $request);
            }
            if (!$result instanceof Request && !$result instanceof Response) {
                throw FetchClientException::create(FetchError::InvalidRequestFromInterceptor, get_debug_type($result));
            }
        }
        return $result;
    }

    /** @throws \Throwable */
    private function runRequestError(object $interceptor, \Throwable $error, Request $request): Request|Response
    {
        if (method_exists($interceptor, 'requestError')) {
            $r = $interceptor->requestError($error, $request);
            if (!$r instanceof Request && !$r instanceof Response) {
                throw FetchClientException::create(FetchError::InvalidRequestFromInterceptor, get_debug_type($r));
            }
            return $r;
        }
        throw $error;
    }

    /** @throws \Throwable */
    private function send(Request $request): Response
    {
        try {
            $result = $this->transport->send($request);
        } catch (\Throwable $e) {
            $result = $this->runResponseError($e, $request);
        }
        // a responseError interceptor may return a fresh request to retry
        if ($result instanceof Request) {
            return $this->send($result);
        }
        return $result;
    }

    /** @throws \Throwable */
    private function processResponse(Response $response, Request $request): Response|Request
    {
        $result = $response;
        foreach ($this->interceptors as $interceptor) {
            try {
                if ($result instanceof Request) {
                    break;
                }
                if (method_exists($interceptor, 'response')) {
                    $result = $interceptor->response($result, $request);
                }
            } catch (\Throwable $e) {
                $result = $this->runResponseError($e, $request);
            }
            if (!$result instanceof Response && !$result instanceof Request) {
                throw FetchClientException::create(FetchError::InvalidResponseFromInterceptor, get_debug_type($result));
            }
        }
        return $result;
    }

    /**
     * Runs responseError handlers in order until one recovers. A handler
     * returning a Response stops the chain; returning a Request re-runs
     * the request cycle.
     *
     * @throws \Throwable the original error when no handler recovers
     */
    private function runResponseError(\Throwable $error, Request $request): Response|Request
    {
        foreach ($this->interceptors as $interceptor) {
            if (!method_exists($interceptor, 'responseError')) {
                continue;
            }
            try {
                $result = $interceptor->responseError($error, $request, $this);
                if ($result instanceof Response || $result instanceof Request) {
                    return $result;
                }
            } catch (\Throwable $next) {
                $error = $next;
            }
        }
        throw $error;
    }

    private function trackStart(): void
    {
        $this->isRequesting = (++$this->activeRequestCount) > 0;
    }

    private function trackEnd(): void
    {
        $this->isRequesting = (--$this->activeRequestCount) > 0;
    }
}
