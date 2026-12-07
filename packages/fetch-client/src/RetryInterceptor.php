<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



/**
 * Retry strategies — mirror of the TS `RetryStrategy`.
 */
enum RetryStrategy: int
{
    case Fixed = 0;
    case Incremental = 1;
    case Exponential = 2;
    case Random = 3;
}

/**
 * Retries failed requests. Config keys (see TS `IRetryConfiguration`):
 * `maxRetries` (3), `interval` (ms, 1000), `strategy`, `minRandomInterval`,
 * `maxRandomInterval`, `doRetry` (callable(Response|Throwable, Request): bool),
 * `beforeRetry` (callable(Request, HttpClient): ?Request).
 *
 * Without `doRetry`, only idempotent methods (GET, HEAD, OPTIONS, PUT,
 * DELETE) are retried.
 */
final class RetryInterceptor
{
    private const IDEMPOTENT = ['GET', 'HEAD', 'OPTIONS', 'PUT', 'DELETE'];

    /** @var array<string, mixed> */
    public readonly array $config;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [])
    {
        $this->config = array_merge([
            'maxRetries' => 3,
            'interval' => 1000,
            'strategy' => RetryStrategy::Fixed,
        ], $config);

        if (($this->config['strategy'] ?? null) === RetryStrategy::Exponential
            && $this->config['interval'] <= 1000) {
            throw FetchClientException::create(FetchError::InvalidExponentialInterval, $this->config['interval']);
        }
    }

    public function request(Request $request): Request
    {
        if ($request->retry === []) {
            $request->retry = $this->config;
            $request->retry['counter'] = 0;
        }
        $request->retry['requestClone'] = $request->clone();
        return $request;
    }

    public function response(Response $response, Request $request): Response
    {
        $request->retry = [];
        return $response;
    }

    /**
     * @throws \Throwable rethrows when the retry budget is exhausted or
     *         `doRetry` declines
     */
    public function responseError(\Throwable $error, Request $request, HttpClient $httpClient): Response
    {
        $cfg = $request->retry;
        // nothing to retry when the request never passed through request()
        if ($cfg === [] || !isset($cfg['requestClone'])) {
            throw $error;
        }
        if ($cfg['counter'] >= $cfg['maxRetries']) {
            $request->retry = [];
            throw $error;
        }

        $doRetry = $cfg['doRetry'] ?? null;
        $retry = $doRetry !== null
            ? $doRetry($error, $request)
            : in_array(strtoupper($request->method), self::IDEMPOTENT, true);
        if (!$retry) {
            throw $error;
        }

        $cfg['counter']++;
        usleep(max(0, $this->calculateDelay($cfg)) * 1000);

        $newRequest = $cfg['requestClone']->clone();
        $newRequest->retry = $cfg;
        $beforeRetry = $cfg['beforeRetry'] ?? null;
        if ($beforeRetry !== null) {
            $newRequest = $beforeRetry($newRequest, $httpClient) ?? $newRequest;
        }
        return $httpClient->fetch($newRequest);
    }

    /** @param array<string, mixed> $cfg */
    private function calculateDelay(array $cfg): int
    {
        $strategy = $cfg['strategy'];
        if ($strategy instanceof \Closure) {
            return (int) $strategy((int) $cfg['counter']);
        }
        $interval = (int) $cfg['interval'];
        $counter = (int) $cfg['counter'];
        return match ($strategy) {
            RetryStrategy::Fixed => $interval,
            RetryStrategy::Incremental => $interval * $counter,
            RetryStrategy::Exponential => $counter === 1 ? $interval : (int) (($interval ** $counter) / 1000),
            RetryStrategy::Random => random_int(
                (int) ($cfg['minRandomInterval'] ?? 0),
                (int) ($cfg['maxRandomInterval'] ?? 60000),
            ),
            default => $interval,
        };
    }
}
