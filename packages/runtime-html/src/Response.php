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

    /** Case-insensitive header lookup; list values join with ', '. */
    public function header(string $name, ?string $default = null): ?string
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return is_array($v) ? implode(', ', $v) : $v;
            }
        }
        return $default;
    }

    /** Return a copy with a different status code. */
    public function withStatus(int $status): self
    {
        return new self($status, $this->headers, $this->body);
    }

    /**
     * Return a copy with the header set. With `$replace` (default)
     * same-named entries (any case) are replaced; without it the value
     * is appended, promoting the entry to a list.
     */
    public function withHeader(string $name, string $value, bool $replace = true): self
    {
        if (str_contains($name, "\r") || str_contains($name, "\n")
            || str_contains($value, "\r") || str_contains($value, "\n")) {
            throw new \InvalidArgumentException('Header name and value must not contain CR or LF characters.');
        }
        $headers = $this->headers;
        if ($replace) {
            foreach (array_keys($headers) as $k) {
                if (strcasecmp($k, $name) === 0) {
                    unset($headers[$k]);
                }
            }
            $headers[$name] = $value;
            return new self($this->status, $headers, $this->body);
        }
        $existing = null;
        foreach ($headers as $k => $_) {
            if (strcasecmp($k, $name) === 0) {
                $existing = $k;
                break;
            }
        }
        if ($existing === null) {
            $headers[$name] = $value;
        } else {
            $current = $headers[$existing];
            $headers[$existing] = is_array($current) ? [...$current, $value] : [$current, $value];
        }
        return new self($this->status, $headers, $this->body);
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
