<?php

declare(strict_types=1);

namespace Aurelia\I18n;

/**
 * Process-level translator: loaded resources are cached on this
 * root-container singleton; locale lives on the request-scoped `I18N`.
 */
final class I18nTranslator
{
    /** @var array<string, true> */
    private array $missingFiles = [];

    public function __construct(
        public readonly I18nConfigurationOptions $options = new I18nConfigurationOptions(),
    ) {
    }

    /** @return list<string> lng + fallback chain */
    public function languageChain(string $lng): array
    {
        $fallback = $this->options->fallbackLng;
        $fallbacks = is_array($fallback) ? $fallback : [$fallback];
        return array_values(array_unique([$lng, ...$fallbacks]));
    }

    /**
     * Resolve `ns:key` (or key in defaultNS) for `$lng` with fallback
     * chain, then apply context/plural suffix selection and
     * `{{}}`-interpolation + `$t()` nesting.
     *
     * @param array<string, mixed> $params
     */
    public function translate(string $key, array $params, string $lng, int $depth = 0): ?string
    {
        if ($depth >= 10) {
            // circular $t() references must not recurse forever
            return null;
        }
        [$ns, $keyPart] = $this->splitNs($key);
        foreach ($this->languageChain($lng) as $candidate) {
            $value = $this->lookup($candidate, $ns, $keyPart, $params);
            if ($value !== null) {
                return $this->interpolate($value, $params, $candidate, $depth);
            }
        }
        return null;
    }

    /** @return array{0: string, 1: string} [ns, key] */
    public function splitNs(string $key): array
    {
        $sep = $this->options->nsSeparator;
        if ($sep !== '' && str_contains($key, $sep)) {
            [$ns, $rest] = explode($sep, $key, 2);
            if (in_array($ns, $this->options->ns, true)) {
                return [$ns, $rest];
            }
        }
        return [$this->options->defaultNS, $key];
    }

    /** @param array<string, mixed> $params */
    private function lookup(string $lng, string $ns, string $key, array $params): ?string
    {
        $nsTable = $this->nsTable($lng, $ns);
        if ($nsTable === null) {
            return null;
        }
        // context+plural suffix candidates, i18next order:
        // key_context_plural > key_plural > key_context > key
        $context = $params['context'] ?? null;
        $plural = null;
        if (array_key_exists('count', $params)) {
            $plural = $this->pluralCategory($lng, $params['count']);
        }
        $candidates = [];
        if ($context !== null && $plural !== null) {
            $candidates[] = "{$key}_{$context}_{$plural}";
        }
        if ($plural !== null) {
            $candidates[] = "{$key}_{$plural}";
            // exact-match plurals take precedence in i18next (=N)
            array_unshift($candidates, "{$key}_{$params['count']}");
        }
        if ($context !== null) {
            $candidates[] = "{$key}_{$context}";
        }
        $candidates[] = $key;

        foreach ($candidates as $candidate) {
            $value = $this->dig($nsTable, $candidate);
            if (is_string($value)) {
                return $value;
            }
        }
        return null;
    }

    /**
     * ICU plural category for `$count` in `$lng` via MessageFormatter.
     */
    public function pluralCategory(string $lng, mixed $count): string
    {
        $result = \MessageFormatter::formatMessage(
            $lng,
            '{count, plural, zero{zero} one{one} two{two} few{few} many{many} other{other}}',
            ['count' => is_numeric($count) ? $count + 0 : 0],
        );
        return is_string($result) && $result !== '' ? $result : 'other';
    }

    /** @return array<string, string>|null */
    private function nsTable(string $lng, string $ns): ?array
    {
        $table = $this->options->resources[$lng][$ns] ?? null;
        if ($table !== null) {
            return $table;
        }
        // path traversal guard — $lng can come from user input
        foreach ([$lng, $ns] as $seg) {
            if (str_contains($seg, '/') || str_contains($seg, '\\') || str_contains($seg, "\0") || str_contains($seg, '..')) {
                return null;
            }
        }
        $path = $this->options->resourcesPath;
        if ($path !== null) {
            $file = rtrim($path, '/') . "/{$lng}/{$ns}.json";
            if (isset($this->missingFiles[$file])) {
                return null;
            }
            if (is_file($file)) {
                $decoded = json_decode((string) file_get_contents($file), true);
                if (is_array($decoded)) {
                    // cache lazily-loaded file resources on the options
                    $this->options->resources[$lng][$ns] = $decoded;
                    return $decoded;
                }
            }
            $this->missingFiles[$file] = true;
        }
        return null;
    }

    /** @param array<string, mixed> $table */
    private function dig(array $table, string $key): ?string
    {
        $sep = $this->options->keySeparator;
        if ($sep === '') {
            return $table[$key] ?? null;
        }
        $node = $table;
        foreach (explode($sep, $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return null;
            }
            $node = $node[$part];
        }
        return is_string($node) ? $node : null;
    }

    /** @param array<string, mixed> $params */
    private function interpolate(string $template, array $params, string $lng, int $depth = 0): string
    {
        // $t(key) nesting (before interpolation)
        $template = preg_replace_callback(
            '/\$t\(([^)]+)\)/',
            fn (array $m) => $this->translate(trim($m[1]), $params, $lng, $depth + 1) ?? $m[1],
            $template,
        ) ?? $template;
        // {{- x}} raw, {{x}} escaped
        return preg_replace_callback(
            '/\{\{\s*(-?)\s*([^}]+?)\s*\}\}/',
            function (array $m) use ($params) {
                $name = trim($m[2]);
                $value = $params[$name] ?? '';
                $value = is_scalar($value) ? (string) $value : (string) json_encode($value);
                return $m[1] === '-' ? $value : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            },
            $template,
        ) ?? $template;
    }
}
