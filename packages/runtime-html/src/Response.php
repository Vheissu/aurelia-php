<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Server response: status, headers, body; `send()` emits headers (when
 * possible) and the body.
 */
final class Response
{
    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        public readonly int $status = 200,
        public readonly array $headers = [],
        public readonly string $body = '',
    ) {
    }

    /**
     * Emit headers (best effort under CLI) then the body.
     */
    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                foreach ((array) $value as $v) {
                    header($name . ': ' . $v, false);
                }
            }
        }
        echo $this->body;
    }
}
