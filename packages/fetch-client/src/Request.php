<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



/**
 * An HTTP request value object — the PHP counterpart of the fetch API's
 * `Request`. Header names are matched case-insensitively.
 */
final class Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $options transport-level options (curl opts, timeouts)
     * @param array<string, mixed> $retry retry bookkeeping, set by RetryInterceptor
     */
    public function __construct(
        public string $method = 'GET',
        public string $url = '',
        public array $headers = [],
        public string $body = '',
        public array $options = [],
        public array $retry = [],
    ) {
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return $v;
            }
        }
        return null;
    }

    public function setHeader(string $name, string $value): void
    {
        foreach ($this->headers as $k => $_) {
            if (strcasecmp($k, $name) === 0) {
                $this->headers[$k] = $value;
                return;
            }
        }
        $this->headers[$name] = $value;
    }

    public function clone(): static
    {
        return clone $this;
    }
}
