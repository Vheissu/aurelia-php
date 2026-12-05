<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Resources\ValueConverters;

use Aurelia\RuntimeHtml\ValueConverter;

/**
 * `| sort` — PHP sort (copy, no mutation); arg = member name or Closure.
 */
#[ValueConverter(name: 'sort')]
final class SortValueConverter
{
    public function toView(mixed $value, mixed $keyOrFn = null): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $out = $value;
        $assoc = !array_is_list($out);
        if ($keyOrFn instanceof \Closure) {
            $assoc ? uasort($out, $keyOrFn) : usort($out, $keyOrFn);
        } elseif (is_string($keyOrFn) && $keyOrFn !== '') {
            $cmp = static fn (mixed $a, mixed $b): int
                => \Aurelia\Runtime\Operators::getMember($a, $keyOrFn) <=> \Aurelia\Runtime\Operators::getMember($b, $keyOrFn);
            $assoc ? uasort($out, $cmp) : usort($out, $cmp);
        } else {
            $assoc ? asort($out) : sort($out);
        }
        return $out;
    }
}
