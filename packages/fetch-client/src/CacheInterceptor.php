<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



/**
 * In-memory response cache. Cacheable requests (default: GET and HEAD)
 * short-circuit the transport when a stored response is fresh; cacheable
 * responses are stored on their way back.
 *
 * Options:
 * - `methods` (list<string>, default `['GET','HEAD']`)
 * - `ttl` (int|null seconds, default null = cache for the process lifetime)
 * - `filter` (callable(Request): bool — false keeps a request out)
 * - `key` (callable(Request): string — defaults to `METHOD url`)
 */
final class CacheInterceptor
{
    private const DEFAULT_METHODS = ['GET', 'HEAD'];

    /** @var array<string, array{time: int, response: Response}> */
    private array $store = [];

    /** @var \WeakMap<Response, true>|null */
    private ?\WeakMap $hits = null;

    /** @var list<string> */
    private readonly array $methods;
    private readonly ?int $ttl;
    /** @var null|callable(Request): bool */
    private readonly mixed $filter;
    /** @var callable(Request): string */
    private readonly mixed $key;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(array $options = [])
    {
        $this->methods = $options['methods'] ?? self::DEFAULT_METHODS;
        $this->ttl = $options['ttl'] ?? null;
        $this->filter = $options['filter'] ?? null;
        $this->key = $options['key'] ?? static fn (Request $r): string => strtoupper($r->method) . ' ' . $r->url;
    }

    public function request(Request $request): Request|Response
    {
        if (!$this->cacheable($request)) {
            return $request;
        }
        $key = ($this->key)($request);
        $entry = $this->store[$key] ?? null;
        if ($entry === null) {
            return $request;
        }
        if ($this->ttl !== null && time() - $entry['time'] >= $this->ttl) {
            unset($this->store[$key]);
            return $request;
        }
        $clone = $entry['response']->clone();
        // mark the hit so response() does not treat it as a fresh
        // transport result and reset the entry's expiry time
        $this->hits ??= new \WeakMap();
        $this->hits[$clone] = true;
        return $clone;
    }

    public function response(Response $response, Request $request): Response
    {
        if (isset($this->hits[$response])) {
            return $response;
        }
        // only successful (2xx) responses are cached — error pages
        // must not poison the cache
        if ($this->cacheable($request) && $response->ok) {
            $this->store[($this->key)($request)] = ['time' => time(), 'response' => $response->clone()];
        }
        return $response;
    }

    private function cacheable(Request $request): bool
    {
        if (!in_array(strtoupper($request->method), $this->methods, true)) {
            return false;
        }
        $filter = $this->filter;
        return $filter === null || $filter($request);
    }

    /** @internal */
    public function clear(): void
    {
        $this->store = [];
    }
}
