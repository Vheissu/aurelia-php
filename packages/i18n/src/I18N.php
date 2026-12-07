<?php

declare(strict_types=1);

namespace Aurelia\I18n;

use Aurelia\RuntimeHtml\Request;

/**
 * Request-scoped i18n service: current locale + tr/nf/df/rt. Created per
 * request container; locale negotiates from the `Request`'s
 * Accept-Language unless overridden via `setLocale` or options `lng`.
 */
final class I18N
{
    private string $locale;

    public function __construct(
        public readonly I18nTranslator $translator = new I18nTranslator(),
        ?Request $request = null,
    ) {
        $this->locale = $request !== null
            ? ($this->negotiate($request) ?? $this->translator->options->lng)
            : $this->translator->options->lng;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    /**
     * Translate a key (first hit wins when a list is given).
     *
     * @param string|list<string> $key
     * @param array<string, mixed> $options
     */
    public function tr(string|array $key, array $options = []): string
    {
        $keys = is_array($key) ? $key : [$key];
        $lng = $options['lng'] ?? $this->locale;
        $params = $options['params'] ?? $options;
        foreach ($keys as $k) {
            $result = $this->translator->translate($k, $params, $lng);
            if ($result !== null) {
                return $result;
            }
        }
        return $options['defaultValue'] ?? $keys[0];
    }

    /**
     * Intl.NumberFormat-ish: options keys `style` ('decimal'|'currency'|
     * 'percent'), `currency`, `minimumFractionDigits`,
     * `maximumFractionDigits`, `useGrouping`.
     *
     * @param array<string, mixed> $options
     */
    public function nf(int|float $number, array $options = [], ?string $locale = null): string
    {
        $locale ??= $this->locale;
        $style = match ($options['style'] ?? 'decimal') {
            'currency' => \NumberFormatter::CURRENCY,
            'percent' => \NumberFormatter::PERCENT,
            default => \NumberFormatter::DECIMAL,
        };
        $fmt = new \NumberFormatter($locale, $style);
        foreach ([
            'minimumFractionDigits' => \NumberFormatter::MIN_FRACTION_DIGITS,
            'maximumFractionDigits' => \NumberFormatter::MAX_FRACTION_DIGITS,
            'minimumIntegerDigits' => \NumberFormatter::MIN_INTEGER_DIGITS,
        ] as $opt => $attr) {
            if (isset($options[$opt])) {
                $fmt->setAttribute($attr, (int) $options[$opt]);
            }
        }
        if (isset($options['useGrouping'])) {
            $fmt->setAttribute(\NumberFormatter::GROUPING_USED, (int) $options['useGrouping']);
        }
        if ($style === \NumberFormatter::CURRENCY) {
            return (string) $fmt->formatCurrency($number, $options['currency'] ?? 'USD');
        }
        return (string) $fmt->format($number);
    }

    /**
     * Intl.DateTimeFormat-ish: `dateStyle`/`timeStyle` ('full','long',
     * 'medium','short') or `pattern`.
     *
     * @param array<string, mixed> $options
     */
    public function df(\DateTimeInterface|int|string $date, array $options = [], ?string $locale = null): string
    {
        $locale ??= $this->locale;
        if (!$date instanceof \DateTimeInterface) {
            $date = is_int($date) ? new \DateTimeImmutable('@' . $date) : new \DateTimeImmutable($date);
        }
        $styleMap = [
            'full' => \IntlDateFormatter::FULL,
            'long' => \IntlDateFormatter::LONG,
            'medium' => \IntlDateFormatter::MEDIUM,
            'short' => \IntlDateFormatter::SHORT,
            'none' => \IntlDateFormatter::NONE,
        ];
        $dateStyle = $styleMap[$options['dateStyle'] ?? 'medium'] ?? \IntlDateFormatter::MEDIUM;
        $timeStyle = $styleMap[$options['timeStyle'] ?? 'none'] ?? \IntlDateFormatter::NONE;
        $fmt = new \IntlDateFormatter(
            $locale,
            $dateStyle,
            $timeStyle,
            $options['timeZone'] ?? null,
            null,
            $options['pattern'] ?? null,
        );
        return (string) $fmt->format($date);
    }

    /**
     * Relative time ('2 days ago' style) — English built-in strings only
     * (documented limitation; other locales render English).
     *
     * @param array<string, mixed> $options
     */
    public function rt(\DateTimeInterface|int|string $date, array $options = [], ?\DateTimeInterface $base = null): string
    {
        if (!$date instanceof \DateTimeInterface) {
            $date = is_int($date) ? new \DateTimeImmutable('@' . $date) : new \DateTimeImmutable($date);
        }
        $base ??= new \DateTimeImmutable();
        $diff = $date->getTimestamp() - $base->getTimestamp();
        $abs = abs($diff);
        [$value, $unit] = match (true) {
            $abs < 60 => [$diff, 'second'],
            $abs < 3600 => [intdiv($diff, 60), 'minute'],
            $abs < 86400 => [intdiv($diff, 3600), 'hour'],
            $abs < 604800 => [intdiv($diff, 86400), 'day'],
            $abs < 2592000 => [intdiv($diff, 604800), 'week'],
            $abs < 31536000 => [intdiv($diff, 2592000), 'month'],
            default => [intdiv($diff, 31536000), 'year'],
        };
        $a = abs($value);
        $plural = $a === 1 ? $unit : $unit . 's';
        return $value < 0 ? "$a $plural ago" : "in $a $plural";
    }

    /**
     * Best supported language for the request's Accept-Language header.
     */
    public function negotiate(Request $request): ?string
    {
        $header = $request->header('accept-language', '') ?? '';
        if ($header === '') {
            return null;
        }
        $available = array_keys($this->translator->options->resources);
        // file-backed resources advertise their languages too
        $resPath = $this->translator->options->resourcesPath;
        if ($resPath !== null && is_dir($resPath)) {
            foreach (glob(rtrim($resPath, '/') . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $lng = basename($dir);
                if (!in_array($lng, $available, true)) {
                    $available[] = $lng;
                }
            }
        }
        $weighted = [];
        foreach (explode(',', $header) as $part) {
            $sc = strpos($part, ';');
            $tag = trim($sc === false ? $part : substr($part, 0, $sc));
            if ($tag === '') {
                continue;
            }
            $q = 1.0;
            if (preg_match('/;\s*q\s*=\s*([0-9]+(?:\.[0-9]+)?)/i', $part, $qm)) {
                $q = (float) $qm[1];
            }
            if ($q <= 0.0) {
                continue;
            }
            $weighted[$tag] = max($q, $weighted[$tag] ?? 0.0);
        }
        arsort($weighted);
        foreach (array_keys($weighted) as $tag) {
            foreach ($available as $lng) {
                if (strcasecmp($tag, $lng) === 0 || str_starts_with(strtolower($tag), strtolower($lng) . '-')) {
                    return $lng;
                }
            }
            if (in_array($tag, ['*'], true)) {
                return $available[0] ?? null;
            }
        }
        return null;
    }
}
