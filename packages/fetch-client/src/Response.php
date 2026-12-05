<?php

declare(strict_types=1);

namespace Aurelia\FetchClient;



/**
 * An HTTP response value object — the PHP counterpart of the fetch API's
 * `Response`.
 */
final class Response
{
    public readonly bool $ok;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public string $statusText = '',
        public array $headers = [],
        public string $url = '',
        private readonly string $bodyText = '',
    ) {
        $this->ok = $status >= 200 && $status <= 299;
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

    public function text(): string
    {
        return $this->bodyText;
    }

    /** @throws \JsonException when the body is not valid JSON */
    public function json(bool $assoc = true): mixed
    {
        return json_decode($this->bodyText, $assoc, 512, \JSON_THROW_ON_ERROR);
    }

    public function clone(): static
    {
        return clone $this;
    }
}
