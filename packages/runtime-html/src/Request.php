<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

/**
 * Minimal server request value object (method, path, query, headers,
 * body/post, attributes). `fromGlobals()` reads PHP SAPI globals;
 * `fromPsr()` accepts any duck-typed PSR-7-ish request.
 */
final class Request
{
    /**
     * @param array<string, string> $query
     * @param array<string, string|list<string>> $headers
     * @param array<string, mixed> $post
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public readonly string $method = 'GET',
        public readonly string $path = '/',
        public readonly array $query = [],
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly array $post = [],
        public readonly array $attributes = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        if (function_exists('getallheaders')) {
            /** @var array<string, string> $raw */
            $raw = getallheaders() ?: [];
            $headers = $raw;
        } else {
            foreach ($_SERVER as $k => $v) {
                if (str_starts_with($k, 'HTTP_')) {
                    $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($k, 5)))));
                    $headers[$name] = (string) $v;
                }
            }
        }
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        parse_str((string) (parse_url($uri, PHP_URL_QUERY) ?: ''), $query);
        /** @var array<string, string> $query */
        $body = '';
        $input = file_get_contents('php://input');
        if ($input !== false) {
            $body = $input;
        }
        return new self(
            method: strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            path: $path,
            query: $query,
            headers: $headers,
            body: $body,
            post: $_POST,
        );
    }

    /**
     * Duck-typed PSR-7 adapter: getMethod, getUri (getPath/getQuery),
     * getQueryParams, getHeaders, getBody (getContents/__toString).
     */
    public static function fromPsr(object $request): self
    {
        try {
            $method = strtoupper((string) (method_exists($request, 'getMethod') ? $request->getMethod() : 'GET'));
            $uri = method_exists($request, 'getUri') ? $request->getUri() : null;
            $path = is_object($uri) && method_exists($uri, 'getPath') ? (string) $uri->getPath() : '/';
            $query = [];
            if (is_object($uri) && method_exists($uri, 'getQuery')) {
                parse_str((string) $uri->getQuery(), $query);
            }
            /** @var array<string, string> $query */
            /** @var array<string, string> $headers */
            $headers = method_exists($request, 'getHeaders') ? (array) $request->getHeaders() : [];
            $body = method_exists($request, 'getBody') ? (string) $request->getBody() : '';
            /** @var array<string, mixed> $post */
            $post = method_exists($request, 'getParsedBody') ? (array) ($request->getParsedBody() ?? []) : [];
            /** @var array<string, mixed> $attributes */
            $attributes = method_exists($request, 'getAttributes') ? (array) $request->getAttributes() : [];
            return new self($method, $path === '' ? '/' : $path, $query, $headers, $body, $post, $attributes);
        } catch (\Throwable) {
            throw RuntimeHtmlException::create(RuntimeHtmlError::InvalidRequest);
        }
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
}
