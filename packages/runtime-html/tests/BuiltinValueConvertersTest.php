<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The built-in value converters — the PHP
 * replacements for the removed JS shims. Registered by
 * StandardConfiguration; exercised through interpolation.
 */
class BuiltinValueConvertersTest extends TestCase
{
    private function view(string $expr, mixed $value): string
    {
        return Fixture::create('<div>${x | ' . $expr . '}</div>', ['x' => $value])->html();
    }

    private function html(string $tpl, array $ctx): string
    {
        return Fixture::create($tpl, $ctx)->html();
    }

    // ---- case converters ----------------------------------------------------

    #[Test]
    public function upper(): void
    {
        $this->assertSame('<div>ABC</div>', $this->view('upper', 'aBc'));
        // multibyte
        $this->assertSame('<div>ÄÖÜ</div>', $this->view('upper', 'äöü'));
        $this->assertSame('<div>ÉTÉ</div>', $this->view('upper', 'été'));
        // null passes through -> ''
        $this->assertSame('<div></div>', $this->view('upper', null));
    }

    #[Test]
    public function lower(): void
    {
        $this->assertSame('<div>abc</div>', $this->view('lower', 'AbC'));
        $this->assertSame('<div>äöü</div>', $this->view('lower', 'ÄÖÜ'));
        $this->assertSame('<div></div>', $this->view('lower', null));
    }

    #[Test]
    public function ucfirst(): void
    {
        $this->assertSame('<div>Hello</div>', $this->view('ucfirst', 'hello'));
        $this->assertSame('<div>Été</div>', $this->view('ucfirst', 'été'));
        $this->assertSame('<div></div>', $this->view('ucfirst', ''));
        $this->assertSame('<div></div>', $this->view('ucfirst', null));
    }

    #[Test]
    public function title(): void
    {
        $this->assertSame('<div>Hello World</div>', $this->view('title', 'hello world'));
        $this->assertSame('<div></div>', $this->view('title', null));
    }

    #[Test]
    public function trim(): void
    {
        $this->assertSame('<div>x</div>', $this->view('trim', '  x  '));
        $this->assertSame('<div></div>', $this->view('trim', null));
    }

    // ---- introspection -------------------------------------------------------

    #[Test]
    public function count_(): void
    {
        $this->assertSame('<div>5</div>', $this->view('count', 'héllo'));
        $this->assertSame('<div>3</div>', $this->view('count', [1, 2, 3]));
        $this->assertSame('<div>0</div>', $this->view('count', []));
        $this->assertSame('<div>0</div>', $this->view('count', null));
        // the .length shim replacement in repeat contexts
        $this->assertSame(
            '<div>2 items</div>',
            $this->html('<div>${items | count} items</div>', ['items' => ['a', 'b']]),
        );
    }

    #[Test]
    public function json(): void
    {
        $this->assertSame('<div>{"a":1}</div>', $this->view('json', ['a' => 1]));
        $this->assertSame('<div>[1,2]</div>', $this->view('json', [1, 2]));
        $this->assertSame('<div>null</div>', $this->view('json', null));
    }

    // ---- formatting -----------------------------------------------------------

    #[Test]
    public function number(): void
    {
        $this->assertSame('<div>1,235</div>', $this->view('number', 1234.567));
        $this->assertSame('<div>1,234.57</div>', $this->view('number:2', 1234.567));
        $this->assertSame('<div>1.234,57</div>', $this->view('number:2:",": "."', 1234.567));
        $this->assertSame('<div>42</div>', $this->view('number', '42'));
        $this->assertSame('<div>abc</div>', $this->view('number', 'abc'));
        $this->assertSame('<div></div>', $this->view('number', null));
    }

    #[Test]
    public function date(): void
    {
        $dt = new \DateTimeImmutable('2024-03-15 10:30:00', new \DateTimeZone('UTC'));
        $this->assertSame('<div>2024-03-15</div>', $this->view('date', $dt));
        $this->assertSame('<div>15/03/2024</div>', $this->view('date:"d/m/Y"', $dt));
        $this->assertSame('<div>2024-03-15</div>', $this->view('date', '2024-03-15'));
        $this->assertSame('<div>2024-03-15</div>', $this->view('date', 1710500400));
        $this->assertSame('<div></div>', $this->view('date', null));
    }

    // ---- array/string converters ---------------------------------------------

    #[Test]
    public function join(): void
    {
        $this->assertSame('<div>a, b, c</div>', $this->view('join', ['a', 'b', 'c']));
        $this->assertSame('<div>a-b</div>', $this->view('join:"-"', ['a', 'b']));
        $this->assertSame('<div></div>', $this->view('join', []));
        $this->assertSame('<div></div>', $this->view('join', null));
    }

    #[Test]
    public function split(): void
    {
        $this->assertSame(
            '<div>a, b</div>',
            $this->html('<div>${x | split:"-" | join}</div>', ['x' => 'a-b']),
        );
        // iterate the result
        $this->assertSame(
            '<li>a</li><li>b</li><li>c</li>',
            $this->html('<li repeat.for="p of x | split">${p}</li>', ['x' => 'a,b,c']),
        );
    }

    #[Test]
    public function slice(): void
    {
        $this->assertSame('<div>b, c</div>', $this->view('slice:1:2 | join', ['a', 'b', 'c']));
        $this->assertSame('<div>ell</div>', $this->view('slice:1:3', 'hello'));
        $this->assertSame('<div>lo</div>', $this->view('slice:-2', 'hello'));
    }

    #[Test]
    public function first_last(): void
    {
        $this->assertSame('<div>a</div>', $this->view('first', ['a', 'b']));
        $this->assertSame('<div>b</div>', $this->view('last', ['a', 'b']));
        $this->assertSame('<div>h</div>', $this->view('first', 'hello'));
        $this->assertSame('<div>o</div>', $this->view('last', 'hello'));
        $this->assertSame('<div></div>', $this->view('first', []));
        $this->assertSame('<div></div>', $this->view('last', []));
        $this->assertSame('<div></div>', $this->view('first', null));
    }

    #[Test]
    public function keys_values(): void
    {
        $a = ['x' => 1, 'y' => 2];
        $this->assertSame('<div>x, y</div>', $this->view('keys | join', $a));
        $this->assertSame('<div>1, 2</div>', $this->view('values | join', $a));
    }

    #[Test]
    public function reverse(): void
    {
        $this->assertSame('<div>c-b-a</div>', $this->view('reverse | join:"-"', ['a', 'b', 'c']));
        $this->assertSame('<div>olleh</div>', $this->view('reverse', 'hello'));
    }

    #[Test]
    public function sort(): void
    {
        // PHP sort on a copy — no mutation, reindexes
        $this->assertSame('<div>1-2-3</div>', $this->view('sort | join:"-"', [3, 1, 2]));
        // assoc keeps keys
        $a = ['x' => 3, 'y' => 1];
        $this->assertSame('<div>y:x</div>', $this->view('sort | keys | join:":"', $a));
    }

    #[Test]
    public function sort_by_key(): void
    {
        $items = [['n' => 'b'], ['n' => 'a']];
        $this->assertSame(
            '<div>a-b</div>',
            $this->view('sort:"n" | map:($i => $i.n) | join:"-"', $items),
        );
    }

    #[Test]
    public function sort_by_closure(): void
    {
        $this->assertSame(
            '<div>3-2-1</div>',
            $this->view('sort:(($a, $b) => $b - $a) | join:"-"', [3, 1, 2]),
        );
    }

    #[Test]
    public function filter(): void
    {
        // truthy filter removes falsy values incl. '0' and []
        $this->assertSame('<div>1-2</div>', $this->view('filter | join:"-"', [0, 1, '', 2, '0']));
        // Closure arg (ARRAY_FILTER_USE_BOTH: value, key)
        $this->assertSame(
            '<div>2-4</div>',
            $this->view('filter:($v => $v % 2 === 0) | join:"-"', [1, 2, 3, 4]),
        );
        $this->assertSame(
            '<div>2</div>',
            $this->view('filter:(($v, $k) => $k === "b") | join:"-"', ['a' => 1, 'b' => 2]),
        );
        $this->assertSame('<div></div>', $this->view('filter | join', null));
    }

    #[Test]
    public function map(): void
    {
        $this->assertSame(
            '<div>2-4-6</div>',
            $this->view('map:($v => $v * 2) | join:"-"', [1, 2, 3]),
        );
        // keys preserved
        $this->assertSame(
            '<div>x=2-y=4</div>',
            $this->view('map:(($v, $k) => $k + "=" + $v * 2) | join:"-"', ['x' => 1, 'y' => 2]),
        );
    }

    #[Test]
    public function default_(): void
    {
        $this->assertSame('<div>anon</div>', $this->view('default:"anon"', null));
        $this->assertSame('<div>anon</div>', $this->view('default:"anon"', ''));
        $this->assertSame('<div>x</div>', $this->view('default:"anon"', 'x'));
        // '0' is not null/'' — passes through
        $this->assertSame('<div>0</div>', $this->view('default:"anon"', '0'));
        $this->assertSame('<div></div>', $this->view('default', null));
    }

    #[Test]
    public function truncate(): void
    {
        $this->assertSame('<div>hel…</div>', $this->view('truncate:3', 'hello'));
        $this->assertSame('<div>hel--</div>', $this->view('truncate:3:"--"', 'hello'));
        $this->assertSame('<div>hi</div>', $this->view('truncate:3', 'hi'));
        // multibyte counts characters
        $this->assertSame('<div>äö…</div>', $this->view('truncate:2', 'äöü'));
        $this->assertSame('<div></div>', $this->view('truncate:3', null));
    }

    // ---- math -----------------------------------------------------------------

    #[Test]
    public function abs_round_floor_ceil(): void
    {
        $this->assertSame('<div>5</div>', $this->view('abs', -5));
        $this->assertSame('<div>2.5</div>', $this->view('abs', -2.5));
        $this->assertSame('<div>3</div>', $this->view('round', 2.6));
        $this->assertSame('<div>2.57</div>', $this->view('round:2', 2.567));
        $this->assertSame('<div>2</div>', $this->view('floor', 2.9));
        $this->assertSame('<div>3</div>', $this->view('ceil', 2.1));
        $this->assertSame('<div>3</div>', $this->view('round', '2.6'));
        $this->assertSame('<div></div>', $this->view('abs', null));
    }

    #[Test]
    public function min_max_sum(): void
    {
        $this->assertSame('<div>1</div>', $this->view('min', [3, 1, 2]));
        $this->assertSame('<div>3</div>', $this->view('max', [3, 1, 2]));
        $this->assertSame('<div>6</div>', $this->view('sum', [3, 1, 2]));
        $this->assertSame('<div>0</div>', $this->view('sum', []));
    }

    // ---- overrides ----------------------------------------------------------------

    #[Test]
    public function appConverterOverridesBuiltin(): void
    {
        // last registration wins: an app `upper` replaces the built-in
        $f = Fixture::create(
            '<div>${x | upper}</div>',
            ['x' => 'abc'],
            [AppUpperConverter::class],
        );
        $f->assertHtml('<div>[ABC]</div>');
    }

    #[Test]
    public function appConverterInChildScopeShadowsBuiltin(): void
    {
        // a converter in a component's dependencies shadows the global
        // built-in inside that component's subtree only
        $f = Fixture::create(
            '<shadow-host x.bind="x"></shadow-host><div>${x | upper}</div>',
            ['x' => 'abc'],
            [ShadowHost::class],
        );
        $f->assertHtml('<shadow-host><b>[ABC]</b></shadow-host><div>ABC</div>');
    }

    // ---- composition -------------------------------------------------------------

    /**
     * Converters chain left to right and mix with Elvis/`??`.
     * @return iterable<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function chainCases(): iterable
    {
        yield 'elvis default chain' => ['${n ?: "x" | upper}', 'X', ['n' => '']];
        yield 'converter then converter' => ['${s | upper | reverse}', 'OLLEH', ['s' => 'hello']];
        yield 'repeat over filtered' => [
            '<li repeat.for="v of xs | filter:($v => $v > 1) | sort">${v}</li>',
            '<li>2</li><li>3</li>',
            ['xs' => [3, 1, 2]],
        ];
        yield 'count of keys' => ['${m | keys | count}', '2', ['m' => ['a' => 1, 'b' => 2]]];
    }

    #[DataProvider('chainCases')]
    #[Test]
    public function convertersCompose(string $tpl, string $expected, array $ctx): void
    {
        $this->assertSame($expected, $this->html($tpl, $ctx));
    }
}

#[\Aurelia\RuntimeHtml\ValueConverter(name: 'upper')]
class AppUpperConverter
{
    public function toView(mixed $value): string
    {
        return '[' . mb_strtoupper((string) $value) . ']';
    }
}

#[\Aurelia\RuntimeHtml\CustomElement(
    name: 'shadow-host',
    template: '<b>${x | upper}</b>',
    bindables: ['x'],
    dependencies: [AppUpperConverter::class],
)]
class ShadowHost
{
    public mixed $x = null;
}
