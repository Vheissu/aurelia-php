<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



/**
 * Fluent configuration for `HttpClient` — port of the TS
 * `HttpClientConfiguration`.
 *
 * An interceptor is any object exposing `request(Request): Request|Response`,
 * `requestError(\Throwable, Request)`, `response(Response, Request)`,
 * `responseError(\Throwable, Request, HttpClient)` — all optional
 * (duck-typed like the TS `IFetchInterceptor`).
 */
final class HttpClientConfiguration
{
    public string $baseUrl = '';

    /**
     * Request defaults merged under each request's `init`: `method`,
     * `headers`, `body`, `options`.
     *
     * @var array<array-key, mixed>
     */
    public array $defaults = [];

    /** @var list<object> */
    public array $interceptors = [];

    public function withBaseUrl(string $baseUrl): static
    {
        $this->baseUrl = $baseUrl;
        return $this;
    }

    /** @param array<string, mixed> $defaults */
    public function withDefaults(array $defaults): static
    {
        $this->defaults = $defaults;
        return $this;
    }

    public function withInterceptor(object $interceptor): static
    {
        $this->interceptors[] = $interceptor;
        return $this;
    }

    /**
     * Same-origin credentials + rejectErrorResponses — the usual defaults.
     */
    public function useStandardConfiguration(): static
    {
        $this->defaults = array_merge(['credentials' => 'same-origin'], $this->defaults);
        return $this->rejectErrorResponses();
    }

    /**
     * Responses outside 200-299 reject instead of resolving. The thrown
     * `FetchClientException` carries the response on `->response`.
     */
    public function rejectErrorResponses(): static
    {
        return $this->withInterceptor(new class {
            public function response(Response $response): Response
            {
                if (!$response->ok) {
                    throw new FetchClientException(
                        FetchError::ErrorResponse,
                        "response status {$response->status} is not ok",
                        $response,
                    );
                }
                return $response;
            }
        });
    }

    /** @param array<string, mixed> $config see RetryInterceptor */
    public function withRetry(array $config = []): static
    {
        return $this->withInterceptor(new RetryInterceptor($config));
    }

    /** @param array<string, mixed> $options see CacheInterceptor */
    public function withCache(array $options = []): static
    {
        return $this->withInterceptor(new CacheInterceptor($options));
    }
}
