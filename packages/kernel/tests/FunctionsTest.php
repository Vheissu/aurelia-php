<?php

declare(strict_types=1);

namespace Aurelia\Kernel\Tests;

use Aurelia\Kernel\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class FunctionsTest extends TestCase
{
    /**
     * Cases ported from packages/__tests__/src/1-kernel (kernel/src/functions.ts behavior).
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function camelCaseCases(): iterable
    {
        yield 'simple' => ['fooBar', 'fooBar'];
        yield 'pascal input' => ['fooBar', 'FooBar'];
        yield 'acronym tail' => ['fooBar', 'fooBAR'];
        yield 'acronym mid' => ['uaFoo', 'uaFOO'];
        yield 'hyphens' => ['fooBar', 'foo-bar'];
        yield 'underscores' => ['fooBar', 'foo_bar'];
        yield 'spaces' => ['fooBar', 'foo bar'];
        yield 'dots' => ['fooBar', 'foo.bar'];
        yield 'single' => ['f', 'f'];
        yield 'all upper' => ['foo', 'FOO'];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('camelCaseCases')]
    #[Test]
    public function camelCase(string $expected, string $input): void
    {
        $this->assertSame($expected, Str::camelCase($input));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function kebabCaseCases(): iterable
    {
        yield 'camel' => ['foo-bar', 'fooBar'];
        yield 'pascal' => ['foo-bar', 'FooBar'];
        yield 'acronym' => ['foo-bar', 'fooBAR'];
        yield 'acronym mid' => ['u-a-foo', 'uAFoo'];
        yield 'already' => ['foo-bar', 'foo-bar'];
        yield 'underscores' => ['foo-bar', 'foo_bar'];
        yield 'spaces' => ['foo-bar', 'foo bar'];
        yield 'dots' => ['foo-bar', 'foo.bar'];
        yield 'single' => ['f', 'f'];
        yield 'all upper' => ['foo', 'FOO'];
    }

    #[DataProvider('kebabCaseCases')]
    #[Test]
    public function kebabCase(string $expected, string $input): void
    {
        $this->assertSame($expected, Str::kebabCase($input));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function pascalCaseCases(): iterable
    {
        yield 'camel' => ['FooBar', 'fooBar'];
        yield 'pascal' => ['FooBar', 'FooBar'];
        yield 'hyphens' => ['FooBar', 'foo-bar'];
        yield 'single' => ['F', 'f'];
    }

    #[DataProvider('pascalCaseCases')]
    #[Test]
    public function pascalCase(string $expected, string $input): void
    {
        $this->assertSame($expected, Str::pascalCase($input));
    }
}
