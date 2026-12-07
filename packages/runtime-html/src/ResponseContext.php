<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Request-scoped response mutator. `Aurelia::handle()` registers an
 * instance on the request container so routed pages, lifecycle hooks
 * and AppTasks can customize the outgoing HTTP status, headers and
 * cookies via DI:
 *
 * ```php
 * public function __construct(private readonly ResponseContext $response) {}
 * ```
 */
final class ResponseContext
{
    private ?int $status = null;

    /** @var array<string, string|list<string>> */
    private array $headers = [];

    /** Set the response status code; overrides the routed default. */
    public function status(int $code): self
    {
        $this->status = $code;
        return $this;
    }

    /** The explicitly set status, or null when untouched. */
    public function getStatus(): ?int
    {
        return $this->status;
    }

    /**
     * Set a header. With `$replace` (default) any existing entry of the
     * same name (any case) is replaced; without it the value is appended,
     * promoting the entry to a list — e.g. multiple `Set-Cookie` headers.
     */
    public function header(string $name, string $value, bool $replace = true): self
    {
        self::assertNoCrlf($name, $value);
        if ($replace) {
            foreach (array_keys($this->headers) as $k) {
                if (strcasecmp($k, $name) === 0) {
                    unset($this->headers[$k]);
                }
            }
            $this->headers[$name] = $value;
            return $this;
        }
        $existing = null;
        foreach ($this->headers as $k => $_) {
            if (strcasecmp($k, $name) === 0) {
                $existing = $k;
                break;
            }
        }
        if ($existing === null) {
            $this->headers[$name] = $value;
        } else {
            $current = $this->headers[$existing];
            $this->headers[$existing] = is_array($current) ? [...$current, $value] : [$current, $value];
        }
        return $this;
    }

    /** Remove every header entry matching `$name` case-insensitively. */
    public function removeHeader(string $name): self
    {
        foreach (array_keys($this->headers) as $k) {
            if (strcasecmp($k, $name) === 0) {
                unset($this->headers[$k]);
            }
        }
        return $this;
    }

    /** Case-insensitive presence check. */
    public function hasHeader(string $name): bool
    {
        foreach ($this->headers as $k => $_) {
            if (strcasecmp($k, $name) === 0) {
                return true;
            }
        }
        return false;
    }

    /** Case-insensitive lookup; list values join with ', '. */
    public function getHeader(string $name): ?string
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return is_array($v) ? implode(', ', $v) : $v;
            }
        }
        return null;
    }

    /** @return array<string, string|list<string>> */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Emit a `Set-Cookie` header (appended — multiple cookies survive).
     *
     * @param array{expires?: int|\DateTimeInterface, maxAge?: int, path?: string, domain?: string, secure?: bool, httpOnly?: bool, sameSite?: string} $options
     */
    public function cookie(string $name, string $value, array $options = []): self
    {
        if ($name === '' || preg_match('/[=;\s]/', $name) === 1) {
            throw new \InvalidArgumentException('Cookie name must not be empty or contain =, ;, whitespace, CR or LF.');
        }
        $parts = [$name . '=' . rawurlencode($value)];
        $expires = $options['expires'] ?? null;
        if ($expires !== null) {
            $ts = $expires instanceof \DateTimeInterface ? $expires->getTimestamp() : (int) $expires;
            $parts[] = 'Expires=' . gmdate('D, d M Y H:i:s \G\M\T', $ts);
        }
        if (isset($options['maxAge'])) {
            $parts[] = 'Max-Age=' . $options['maxAge'];
        }
        $path = $options['path'] ?? '/';
        if ($path !== '') {
            $parts[] = 'Path=' . $path;
        }
        $domain = $options['domain'] ?? '';
        if ($domain !== '') {
            $parts[] = 'Domain=' . $domain;
        }
        if ($options['secure'] ?? false) {
            $parts[] = 'Secure';
        }
        if ($options['httpOnly'] ?? true) {
            $parts[] = 'HttpOnly';
        }
        $sameSite = $options['sameSite'] ?? 'Lax';
        if ($sameSite !== '') {
            $parts[] = 'SameSite=' . $sameSite;
        }
        return $this->header('Set-Cookie', implode('; ', $parts), replace: false);
    }

    /**
     * Merge the context's headers over a set of defaults: context
     * entries replace same-named default keys case-insensitively.
     *
     * @param array<string, string|list<string>> $defaults
     * @return array<string, string|list<string>>
     */
    public function mergeHeaders(array $defaults): array
    {
        $merged = $defaults;
        foreach ($this->headers as $name => $value) {
            foreach (array_keys($merged) as $k) {
                if (strcasecmp($k, $name) === 0) {
                    unset($merged[$k]);
                }
            }
            $merged[$name] = $value;
        }
        return $merged;
    }

    private static function assertNoCrlf(string $name, string $value): void
    {
        if (str_contains($name, "\r") || str_contains($name, "\n")
            || str_contains($value, "\r") || str_contains($value, "\n")) {
            throw new \InvalidArgumentException('Header name and value must not contain CR or LF characters.');
        }
    }
}
