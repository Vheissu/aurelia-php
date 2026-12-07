<?php

declare(strict_types=1);

namespace Aurelia\RouteRecognizer\Tests;

use Aurelia\RouteRecognizer\Parameter;
use Aurelia\RouteRecognizer\RouteRecognizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Port of aurelia-core packages/__tests__/src/router-direct/
 * route-recognizer.spec.ts — the full data-driven recognize table plus
 * the clashing-pattern tests.
 */
final class RouteRecognizerTest extends TestCase
{
    /**
     * The recognizeSpecs table from the TS spec, verbatim: each spec has
     * routes [[path, Parameter[]], ...] and tests [input, expectedPathOrNull, expectedParamsOrNull].
     *
     * @return list<array{routes: list<array{0: string, 1: list<Parameter>}>, tests: list<array{0: string, 1: ?string, 2: ?array}>}>
     */
    private static function specs(): array
    {
        return [

    // #region 1-depth static routes
    [
      'routes' => [
        ['', []]
      ],
      'tests' => [
        ['',   '',   null],
        ['a',  null, null],
      ],
    ],
    [
      'routes' => [
        ['a', []]
      ],
      'tests' => [
        ['',   null, null],
        ['a',  'a',  null],
        ['b',  null, null],
        ['aa', null, null],
      ],
    ],
    [
      'routes' => [
        ['', []],
        ['a', []],
      ],
      'tests' => [
        ['',   '',   null],
        ['a',  'a',  null],
        ['b',  null, null],
        ['aa', null, null],
      ],
    ],
    [
      'routes' => [
        ['aa', []],
      ],
      'tests' => [
        ['',    null, null],
        ['a',   null, null],
        ['aa',  'aa', null],
        ['ab',  null, null],
        ['ba',  null, null],
        ['aaa', null, null],
      ],
    ],
    [
      'routes' => [
        ['aaa', []],
      ],
      'tests' => [
        ['',     null,  null],
        ['a',    null,  null],
        ['aa',   null,  null],
        ['aaa',  'aaa', null],
        ['aab',  null,  null],
        ['baa',  null,  null],
        ['aba',  null,  null],
        ['aaaa', null,  null],
      ],
    ],
    [
      'routes' => [
        ['a',[]],
        ['aa',[]],
      ],
      'tests' => [
        ['',    null, null],
        ['a',   'a',  null],
        ['aa',  'aa', null],
        ['aaa', null, null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',     null,  null],
        ['a',    'a',   null],
        ['aa',   null,  null],
        ['aaa',  'aaa', null],
        ['aaaa', null,  null],
      ],
    ],
    [
      'routes' => [
        ['aa', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',     null,  null],
        ['a',    null,  null],
        ['aa',   'aa',  null],
        ['aaa',  'aaa', null],
        ['aaaa', null,  null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',     null,  null],
        ['a',    'a',   null],
        ['aa',   'aa',  null],
        ['aaa',  'aaa', null],
        ['aaaa', null,  null],
      ],
    ],
    // #endregion
    // #region 2-depth static routes
    [
      'routes' => [
        ['a/a', []],
      ],
      'tests' => [
        ['',    null,  null],
        ['a',   null,  null],
        ['aa',  null,  null],
        ['aaa', null,  null],
        ['a/a', 'a/a', null],
        ['a/b', null,  null],
        ['b/a', null,  null],
      ],
    ],
    [
      'routes' => [
        ['', []],
        ['a/a', []],
      ],
      'tests' => [
        ['',    '',    null],
        ['a',   null,  null],
        ['aa',  null,  null],
        ['aaa', null,  null],
        ['a/a', 'a/a', null],
        ['a/b', null,  null],
        ['b/a', null,  null],
      ],
    ],
    [
      'routes' => [
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['aaaa',  null,   null],
        ['a/a',   null,   null],
        ['aa/a',  'aa/a', null],
        ['a/aa',  null,   null],
      ],
    ],
    [
      'routes' => [
        ['a/aa', []],
      ],
      'tests' => [
        ['',     null,   null],
        ['a',    null,   null],
        ['aa',   null,   null],
        ['aaa',  null,   null],
        ['aaaa', null,   null],
        ['a/a',  null,   null],
        ['aa/a', null,   null],
        ['a/aa', 'a/aa', null],
      ],
    ],
    [
      'routes' => [
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   null,    null],
        ['aa/a',  null,    null],
        ['a/aa',  null,    null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['aaaa',  null,   null],
        ['a/a',   'a/a',  null],
        ['aa/a',  'aa/a', null],
        ['a/aa',  null,   null],
      ],
    ],
    [
      'routes' => [
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['aaaa',  null,   null],
        ['a/a',   'a/a',  null],
        ['aa/a',  null,   null],
        ['a/aa',  'a/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a/a', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   'a/a',   null],
        ['aa/a',  null,    null],
        ['a/aa',  null,    null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a/a', []],
        ['aa/a', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   'a/a',   null],
        ['aa/a',  'aa/a',  null],
        ['a/aa',  null,    null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a/a', []],
        ['a/aa', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   'a/a',   null],
        ['aa/a',  null,    null],
        ['a/aa',  'a/aa',  null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a/a', []],
        ['aa/a', []],
        ['a/aa', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   'a/a',   null],
        ['aa/a',  'aa/a',  null],
        ['a/aa',  'a/aa',  null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    // #endregion
    // #region mixed 1,2-depth static routes
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/a', []],
      ],
      'tests' => [
        ['',    null,  null],
        ['a',   'a',   null],
        ['aa',  'aa',  null],
        ['aaa', 'aaa', null],
        ['a/a', 'a/a', null],
      ],
    ],
    [
      'routes' => [
        ['', []],
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/a', []],
      ],
      'tests' => [
        ['',    '',    null],
        ['a',   'a',   null],
        ['aa',  'aa',  null],
        ['aaa', 'aaa', null],
        ['a/a', 'a/a', null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     'a',    null],
        ['aa',    'aa',   null],
        ['aaa',   'aaa',  null],
        ['aaaa',  null,   null],
        ['a/a',   null,   null],
        ['aa/a',  'aa/a', null],
        ['a/aa',  null,   null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',     null,   null],
        ['a',    'a',    null],
        ['aa',   'aa',   null],
        ['aaa',  'aaa',  null],
        ['aaaa', null,   null],
        ['a/a',  null,   null],
        ['aa/a', null,   null],
        ['a/aa', 'a/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a',     null],
        ['aa',    'aa',    null],
        ['aaa',   'aaa',   null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   null,    null],
        ['aa/a',  null,    null],
        ['a/aa',  null,    null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     'a',    null],
        ['aa',    'aa',   null],
        ['aaa',   'aaa',  null],
        ['aaaa',  null,   null],
        ['a/a',   'a/a',  null],
        ['aa/a',  'aa/a', null],
        ['a/aa',  null,   null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     'a',    null],
        ['aa',    'aa',   null],
        ['aaa',   'aaa',  null],
        ['aaaa',  null,   null],
        ['a/a',   'a/a',  null],
        ['aa/a',  null,   null],
        ['a/aa',  'a/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/a', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a',     null],
        ['aa',    'aa',    null],
        ['aaa',   'aaa',   null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   'a/a',   null],
        ['aa/a',  null,    null],
        ['a/aa',  null,    null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/a', []],
        ['aa/a', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a',     null],
        ['aa',    'aa',    null],
        ['aaa',   'aaa',   null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   'a/a',   null],
        ['aa/a',  'aa/a',  null],
        ['a/aa',  null,    null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/a', []],
        ['a/aa', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a',     null],
        ['aa',    'aa',    null],
        ['aaa',   'aaa',   null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   'a/a',   null],
        ['aa/a',  null,    null],
        ['a/aa',  'a/aa',  null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    [
      'routes' => [
        ['a', []],
        ['aa', []],
        ['aaa', []],
        ['a/a', []],
        ['aa/a', []],
        ['a/aa', []],
        ['aa/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a',     null],
        ['aa',    'aa',    null],
        ['aaa',   'aaa',   null],
        ['aaaa',  null,    null],
        ['aaaaa', null,    null],
        ['a/a',   'a/a',   null],
        ['aa/a',  'aa/a',  null],
        ['a/aa',  'a/aa',  null],
        ['aa/aa', 'aa/aa', null],
      ],
    ],
    // #endregion
    // #region 1-depth dynamic routes
    [
      'routes' => [
        [':1', [new Parameter('1', false, false, null)]],
      ],
      'tests' => [
        ['',    null, null],
        ['a',   ':1', [ 1 => 'a' ]],
        ['b',   ':1', [ 1 => 'b' ]],
        ['aa',  ':1', [ 1 => 'aa' ]],
        ['a/a', null, null],
      ],
    ],
    [
      'routes' => [
        ['', []],
        [':1', [new Parameter('1', false, false, null)]],
      ],
      'tests' => [
        ['',    '',   null],
        ['a',   ':1', [ 1 => 'a' ]],
        ['b',   ':1', [ 1 => 'b' ]],
        ['aa',  ':1', [ 1 => 'aa' ]],
        ['a/a', null, null],
      ],
    ],
    [
      'routes' => [
        [':1', [new Parameter('1', false, false, null)]],
        ['a', []],
      ],
      'tests' => [
        ['',    null, null],
        ['a',   'a',  null],
        ['b',   ':1', [ 1 => 'b' ]],
        ['aa',  ':1', [ 1 => 'aa' ]],
        ['a/a', null, null],
      ],
    ],
    [
      'routes' => [
        [':1', [new Parameter('1', false, false, null)]],
        ['a', []],
        ['aa', []],
      ],
      'tests' => [
        ['',    null, null],
        ['a',   'a',  null],
        ['b',   ':1', [ 1 => 'b' ]],
        ['aa',  'aa', null],
        ['aaa', ':1', [ 1 => 'aaa' ]],
        ['a/a', null, null],
      ],
    ],
    [
      'routes' => [
        [':1', [new Parameter('1', false, false, null)]],
        ['a', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',     null,  null],
        ['a',    'a',   null],
        ['aa',   ':1',  [ 1 => 'aa' ]],
        ['aaa',  'aaa', null],
        ['aaaa', ':1',  [ 1 => 'aaaa' ]],
        ['a/a',  null,  null],
      ],
    ],
    [
      'routes' => [
        [':1', [new Parameter('1', false, false, null)]],
        ['aa', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',     null,  null],
        ['a',    ':1',  [ 1 => 'a' ]],
        ['aa',   'aa',  null],
        ['aaa',  'aaa', null],
        ['aaaa', ':1',  [ 1 => 'aaaa' ]],
        ['a/a',  null,  null],
      ],
    ],
    [
      'routes' => [
        [':1', [new Parameter('1', false, false, null)]],
        ['a', []],
        ['aa', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',     null,  null],
        ['a',    'a',   null],
        ['aa',   'aa',  null],
        ['aaa',  'aaa', null],
        ['aaaa', ':1',  [ 1 => 'aaaa' ]],
        ['a/a',  null,  null],
      ],
    ],
    // #endregion
    // #region 2-depth dynamic routes
    // d/s
    [
      'routes' => [
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['a/a',   'a/a',  null],
        ['a/aa',  null,   null],
        ['aa/a',  ':1/a', [ 1 => 'aa' ]],
        ['aa/aa', null,   null],
        ['a/a/a', null,   null],
      ],
    ],
    [
      'routes' => [
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['a/a',   'a/a',  null],
        ['a/aa',  null,   null],
        ['aa/a',  'aa/a', null],
        ['aaa/a', ':1/a', [ 1 => 'aaa' ]],
        ['aa/aa', null,   null],
        ['a/a/a', null,   null],
      ],
    ],
    // s/d
    [
      'routes' => [
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['a/a',   'a/a',  null],
        ['a/aa',  'a/:2', [ 2 => 'aa' ]],
        ['aa/a',  null,   null],
        ['aa/aa', null,   null],
        ['a/a/a', null,   null],
      ],
    ],
    [
      'routes' => [
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['a/a',   'a/a',  null],
        ['a/aa',  'a/aa', null],
        ['a/aaa', 'a/:2', [ 2 => 'aaa' ]],
        ['aa/a',  null,   null],
        ['aa/aa', null,   null],
        ['a/a/a', null,   null],
      ],
    ],
    // d/s + s/d
    [
      'routes' => [
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['a/a',   'a/a',  null],
        ['a/aa',  'a/:2', [ 2 => 'aa' ]],
        ['aa/a',  ':1/a', [ 1 => 'aa' ]],
        ['a/a/a', null,   null],
      ],
    ],
    [
      'routes' => [
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['a/a',   'a/a',  null],
        ['a/aa',  'a/:2', [ 2 => 'aa' ]],
        ['aa/a',  'aa/a', null],
        ['aaa/a', ':1/a', [ 1 => 'aaa' ]],
        ['a/a/a', null,   null],
      ],
    ],
    [
      'routes' => [
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['a/a',   'a/a',  null],
        ['a/aa',  'a/aa', null],
        ['a/aaa', 'a/:2', [ 2 => 'aaa' ]],
        ['aa/a',  ':1/a', [ 1 => 'aa' ]],
        ['a/a/a', null,   null],
      ],
    ],
    [
      'routes' => [
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,   null],
        ['a',     null,   null],
        ['aa',    null,   null],
        ['aaa',   null,   null],
        ['a/a',   'a/a',  null],
        ['a/aa',  'a/aa', null],
        ['a/aaa', 'a/:2', [ 2 => 'aaa' ]],
        ['aa/a',  'aa/a', null],
        ['aaa/a', ':1/a', [ 1 => 'aaa' ]],
        ['a/a/a', null,   null],
      ],
    ],
    // d/d + d/s + s/s
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  ':1/:2', [ 1 => 'a', 2 => 'aa' ]],
        ['aa/a',  ':1/a',  [ 1 => 'aa' ]],
        ['aa/aa', ':1/:2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + d/s*2 + s/s
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   ':1/aa', [ 1 => 'a' ]],
        ['a/aaa',  ':1/:2', [ 1 => 'a', 2 => 'aaa' ]],
        ['aa/a',   ':1/a',  [ 1 => 'aa' ]],
        ['aa/aa',  ':1/aa', [ 1 => 'aa' ]],
        ['aa/aaa', ':1/:2', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s + s/s*2
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  ':1/:2', [ 1 => 'a', 2 => 'aa' ]],
        ['aa/a',  'aa/a',  null],
        ['aaa/a', ':1/a',  [ 1 => 'aaa' ]],
        ['aa/aa', ':1/:2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + d/s*2 + s/s*2
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   ':1/aa', [ 1 => 'a' ]],
        ['a/aaa',  ':1/:2', [ 1 => 'a', 2 => 'aaa' ]],
        ['aa/a',   'aa/a',  null],
        ['aaa/a',  ':1/a',  [ 1 => 'aaa' ]],
        ['aa/aa',  ':1/aa', [ 1 => 'aa' ]],
        ['aa/aaa', ':1/:2', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + s/d + s/s
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',  ':1/:2', [ 1 => 'aa', 2 => 'a' ]],
        ['aa/aa', ':1/:2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + s/d*2 + s/s
    [
      'routes' => [
        [':1/:2',[new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        ['a/:2',[new Parameter('2', false, false, null)]],
        ['aa/:2',[new Parameter('2', false, false, null)]],
        ['a/a',[]],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',   'aa/:2', [ 2 => 'a' ]],
        ['aa/aa',  'aa/:2', [ 2 => 'aa' ]],
        ['aaa/aa', ':1/:2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + s/d + s/s*2
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/aa',  null],
        ['a/aaa', 'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',  ':1/:2', [ 1 => 'aa', 2 => 'a' ]],
        ['aa/aa', ':1/:2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + s/d*2 + s/s*2
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/aa',  null],
        ['a/aaa',  'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',   'aa/:2', [ 2 => 'a' ]],
        ['aa/aa',  'aa/:2', [ 2 => 'aa' ]],
        ['aaa/aa', ':1/:2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s + s/d + s/s
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',  ':1/a',  [ 1 => 'aa' ]],
        ['aa/aa', ':1/:2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + d/s*2 + s/d + s/s
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',   ':1/a',  [ 1 => 'aa' ]],
        ['aa/aa',  ':1/aa', [ 1 => 'aa' ]],
        ['aa/aaa', ':1/:2', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s + s/d*2 + s/s
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',   'aa/:2', [ 2 => 'a' ]],
        ['aa/aa',  'aa/:2', [ 2 => 'aa' ]],
        ['aaa/aa', ':1/:2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s*2 + s/d*2 + s/s
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     'a/a',   null],
        ['a/aa',    'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',    'aa/:2', [ 2 => 'a' ]],
        ['aa/aa',   'aa/:2', [ 2 => 'aa' ]],
        ['aa/aaa',  'aa/:2', [ 2 => 'aaa' ]],
        ['aaa/aa',  ':1/aa', [ 1 => 'aaa' ]],
        ['aaa/aaa', ':1/:2', [ 1 => 'aaa', 2 => 'aaa' ]],
        ['a/a/a',   null,    null],
      ],
    ],
    // d/d + d/s + s/d + s/s*2 #1
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',  'aa/a',  null],
        ['aa/aa', ':1/:2', [ 1 => 'aa', 2 => 'aa' ]],
        ['aaa/a', ':1/a',  [ 1 => 'aaa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + d/s*2 + s/d + s/s*2 #1
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',   'aa/a',  null],
        ['aa/aa',  ':1/aa', [ 1 => 'aa' ]],
        ['aa/aaa', ':1/:2', [ 1 => 'aa', 2 => 'aaa' ]],
        ['aaa/a',  ':1/a',  [ 1 => 'aaa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s + s/d*2 + s/s*2 #1
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',   'aa/a',  null],
        ['aa/aa',  'aa/:2', [ 2 => 'aa' ]],
        ['aaa/a',  ':1/a',  [ 1 => 'aaa' ]],
        ['aaa/aa', ':1/:2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s*2 + s/d*2 + s/s*2 #1
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     'a/a',   null],
        ['a/aa',    'a/:2',  [ 2 => 'aa' ]],
        ['aa/a',    'aa/a',  null],
        ['aa/aa',   'aa/:2', [ 2 => 'aa' ]],
        ['aa/aaa',  'aa/:2', [ 2 => 'aaa' ]],
        ['aaa/a',   ':1/a',  [ 1 => 'aaa' ]],
        ['aaa/aa',  ':1/aa', [ 1 => 'aaa' ]],
        ['aaa/aaa', ':1/:2', [ 1 => 'aaa', 2 => 'aaa' ]],
        ['a/a/a',   null,    null],
      ],
    ],
    // d/d + d/s + s/d + s/s*2 #2
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/aa',  null],
        ['a/aaa', 'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',  ':1/a',  [ 1 => 'aa' ]],
        ['aa/aa', ':1/:2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + d/s*2 + s/d + s/s*2 #2
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/aa',  null],
        ['a/aaa',  'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',   ':1/a',  [ 1 => 'aa' ]],
        ['aa/aa',  ':1/aa', [ 1 => 'aa' ]],
        ['aa/aaa', ':1/:2', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s + s/d*2 + s/s*2 #2
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/aa',  null],
        ['a/aaa',  'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',   'aa/:2', [ 2 => 'a' ]],
        ['aa/aa',  'aa/:2', [ 2 => 'aa' ]],
        ['aaa/a',  ':1/a',  [ 1 => 'aaa' ]],
        ['aaa/aa', ':1/:2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s*2 + s/d*2 + s/s*2 #2
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     'a/a',   null],
        ['a/aa',    'a/aa',  null],
        ['a/aaa',   'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',    'aa/:2', [ 2 => 'a' ]],
        ['aa/aa',   'aa/:2', [ 2 => 'aa' ]],
        ['aa/aaa',  'aa/:2', [ 2 => 'aaa' ]],
        ['aaa/a',   ':1/a',  [ 1 => 'aaa' ]],
        ['aaa/aa',  ':1/aa', [ 1 => 'aaa' ]],
        ['aaa/aaa', ':1/:2', [ 1 => 'aaa', 2 => 'aaa' ]],
        ['a/a/a',   null,    null],
      ],
    ],
    // d/d + d/s + s/d + s/s*3
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     null,    null],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/aa',  null],
        ['a/aaa', 'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',  'aa/a',  null],
        ['aa/aa', ':1/:2', [ 1 => 'aa', 2 => 'aa' ]],
        ['aaa/a', ':1/a',  [ 1 => 'aaa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + d/s*2 + s/d + s/s*3
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/aa',  null],
        ['a/aaa',  'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',   'aa/a',  null],
        ['aa/aa',  ':1/aa', [ 1 => 'aa' ]],
        ['aa/aaa', ':1/:2', [ 1 => 'aa', 2 => 'aaa' ]],
        ['aaa/a',  ':1/a',  [ 1 => 'aaa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s + s/d*2 + s/s*3
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',       null,    null],
        ['a',      null,    null],
        ['aa',     null,    null],
        ['aaa',    null,    null],
        ['a/a',    'a/a',   null],
        ['a/aa',   'a/aa',  null],
        ['a/aaa',  'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',   'aa/a',  null],
        ['aa/aa',  'aa/:2', [ 2 => 'aa' ]],
        ['aaa/a',  ':1/a',  [ 1 => 'aaa' ]],
        ['aaa/aa', ':1/:2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,    null],
      ],
    ],
    // d/d + d/s*2 + s/d*2 + s/s*3
    [
      'routes' => [
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['a/a', []],
        ['a/aa', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     'a/a',   null],
        ['a/aa',    'a/aa',  null],
        ['a/aaa',   'a/:2',  [ 2 => 'aaa' ]],
        ['aa/a',    'aa/a',  null],
        ['aa/aa',   'aa/:2', [ 2 => 'aa' ]],
        ['aa/aaa',  'aa/:2', [ 2 => 'aaa' ]],
        ['aaa/a',   ':1/a',  [ 1 => 'aaa' ]],
        ['aaa/aa',  ':1/aa', [ 1 => 'aaa' ]],
        ['aaa/aaa', ':1/:2', [ 1 => 'aaa', 2 => 'aaa' ]],
        ['a/a/a',   null,    null],
      ],
    ],
    // #endregion
    [
      'routes' => [
        [':1?', [new Parameter('1', true, false, null)]],
      ],
      'tests' => [
        ['',    ':1?', [ 1 => null ]],
        ['a',   ':1?', [ 1 => 'a' ]],
        ['aa',  ':1?', [ 1 => 'aa' ]],
        ['aaa', ':1?', [ 1 => 'aaa' ]],
        ['a/a', null,  null],
      ],
    ],
    // #region 2-depth optional dynamic routes
    // d/s
    [
      'routes' => [
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     ':1?/a', [ 1 => null ]],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  null,    null],
        ['aa/a',  ':1?/a', [ 1 => 'aa' ]],
        ['aa/aa', null,    null],
        ['a/a/a', null,    null],
      ],
    ],
    [
      'routes' => [
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     ':1?/a', [ 1 => null ]],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  null,    null],
        ['aa/a',  'aa/a',  null],
        ['aaa/a', ':1?/a', [ 1 => 'aaa' ]],
        ['aa/aa', null,    null],
        ['a/a/a', null,    null],
      ],
    ],
    // s/d
    [
      'routes' => [
        ['a/:2?',[new Parameter('2', true, false, null)]],
        ['a/a',[]],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a/:2?', [ 2 => null ]],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/:2?', [ 2 => 'aa' ]],
        ['aa/a',  null,    null],
        ['aa/aa', null,    null],
        ['a/a/a', null,    null],
      ],
    ],
    [
      'routes' => [
        ['a/:2?' ,[new Parameter('2', true, false, null)]],
        ['a/a' ,[]],
        ['a/aa' ,[]],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a/:2?', [ 2 => null ]],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/aa',  null],
        ['a/aaa', 'a/:2?', [ 2 => 'aaa' ]],
        ['aa/a',  null,    null],
        ['aa/aa', null,    null],
        ['a/a/a', null,    null],
      ],
    ],
    // d/s + s/d
    [
      'routes' => [
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a/:2?', [ 2 => null ]],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/:2?', [ 2 => 'aa' ]],
        ['aa/a',  ':1?/a', [ 1 => 'aa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    [
      'routes' => [
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a/:2?', [ 2 => null ]],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/:2?', [ 2 => 'aa' ]],
        ['aa/a',  'aa/a',  null],
        ['aaa/a', ':1?/a', [ 1 => 'aaa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    [
      'routes' => [
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a/:2?', [ 2 => null ]],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/aa',  null],
        ['a/aaa', 'a/:2?', [ 2 => 'aaa' ]],
        ['aa/a',  ':1?/a', [ 1 => 'aa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    [
      'routes' => [
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
        ['a/aa', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      null,    null],
        ['a',     'a/:2?', [ 2 => null ]],
        ['aa',    null,    null],
        ['aaa',   null,    null],
        ['a/a',   'a/a',   null],
        ['a/aa',  'a/aa',  null],
        ['a/aaa', 'a/:2?', [ 2 => 'aaa' ]],
        ['aa/a',  'aa/a',  null],
        ['aaa/a', ':1?/a', [ 1 => 'aaa' ]],
        ['a/a/a', null,    null],
      ],
    ],
    // d/d + d/s + s/s
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',     ':1?/a',   [ 1 => null ]],
        ['aa',    ':1?/:2?', [ 1 => 'aa', 2 => null ]],
        ['aaa',   ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',   'a/a',     null],
        ['a/aa',  ':1?/:2?', [ 1 => 'a', 2 => 'aa' ]],
        ['aa/a',  ':1?/a',   [ 1 => 'aa' ]],
        ['aa/aa', ':1?/:2?', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,      null],
      ],
    ],
    // d/d + d/s*2 + s/s
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        [':1?/a', [new Parameter('1', true, false, null)]],
        [':1?/aa', [new Parameter('1', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',      ':1?/a',   [ 1 => null ]],
        ['aa',     ':1?/aa',  [ 1 => null ]],
        ['aaa',    ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',    'a/a',     null],
        ['a/aa',   ':1?/aa',  [ 1 => 'a' ]],
        ['a/aaa',  ':1?/:2?', [ 1 => 'a', 2 => 'aaa' ]],
        ['aa/a',   ':1?/a',   [ 1 => 'aa' ]],
        ['aa/aa',  ':1?/aa',  [ 1 => 'aa' ]],
        ['aa/aaa', ':1?/:2?', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',  null,      null],
      ],
    ],
    // d/d + d/s + s/s*2
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',      ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',     ':1?/a',   [ 1 => null ]],
        ['aa',    ':1?/:2?', [ 1 => 'aa', 2 => null ]],
        ['aaa',   ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',   'a/a',     null],
        ['a/aa',  ':1?/:2?', [ 1 => 'a', 2 => 'aa' ]],
        ['aa/a',  'aa/a',    null],
        ['aaa/a', ':1?/a',   [ 1 => 'aaa' ]],
        ['aa/aa', ':1?/:2?', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,      null],
      ],
    ],
    // d/d + d/s*2 + s/s*2
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        [':1?/a', [new Parameter('1', true, false, null)]],
        [':1?/aa', [new Parameter('1', true, false, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',       ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',      ':1?/a',   [ 1 => null ]],
        ['aa',     ':1?/aa',  [ 1 => null ]],
        ['aaa',    ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',    'a/a',     null],
        ['a/aa',   ':1?/aa',  [ 1 => 'a' ]],
        ['a/aaa',  ':1?/:2?', [ 1 => 'a', 2 => 'aaa' ]],
        ['aa/a',   'aa/a',    null],
        ['aaa/a',  ':1?/a',   [ 1 => 'aaa' ]],
        ['aa/aa',  ':1?/aa',  [ 1 => 'aa' ]],
        ['aa/aaa', ':1?/:2?', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',  null,      null],
      ],
    ],
    // d/d + s/d + s/s
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',     'a/:2?',   [ 2 => null ]],
        ['aa',    ':1?/:2?', [ 1 => 'aa', 2 => null ]],
        ['aaa',   ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',   'a/a',     null],
        ['a/aa',  'a/:2?',   [ 2 => 'aa' ]],
        ['aa/a',  ':1?/:2?', [ 1 => 'aa', 2 => 'a' ]],
        ['aa/aa', ':1?/:2?', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,      null],
      ],
    ],
    // d/d + s/d*2 + s/s
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['aa/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',      'a/:2?',   [ 2 => null ]],
        ['aa',     'aa/:2?',  [ 2 => null ]],
        ['aaa',    ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',    'a/a',     null],
        ['a/aa',   'a/:2?',   [ 2 => 'aa' ]],
        ['aa/a',   'aa/:2?',  [ 2 => 'a' ]],
        ['aa/aa',  'aa/:2?',  [ 2 => 'aa' ]],
        ['aaa/aa', ':1?/:2?', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,      null],
      ],
    ],
    // d/d + s/d + s/s*2
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',      ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',     'a/:2?',   [ 2 => null ]],
        ['aa',    ':1?/:2?', [ 1 => 'aa', 2 => null ]],
        ['aaa',   ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',   'a/a',     null],
        ['a/aa',  'a/aa',    null],
        ['a/aaa', 'a/:2?',   [ 2 => 'aaa' ]],
        ['aa/a',  ':1?/:2?', [ 1 => 'aa', 2 => 'a' ]],
        ['aa/aa', ':1?/:2?', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,      null],
      ],
    ],
    // d/d + s/d*2 + s/s*2
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['aa/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',       ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',      'a/:2?',   [ 2 => null ]],
        ['aa',     'aa/:2?',  [ 2 => null ]],
        ['aaa',    ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',    'a/a',     null],
        ['a/aa',   'a/aa',    null],
        ['a/aaa',  'a/:2?',   [ 2 => 'aaa' ]],
        ['aa/a',   'aa/:2?',  [ 2 => 'a' ]],
        ['aa/aa',  'aa/:2?',  [ 2 => 'aa' ]],
        ['aaa/aa', ':1?/:2?', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,      null],
      ],
    ],
    // d/d + d/s + s/d + s/s
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',      ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',     'a/:2?',   [ 2 => null ]],
        ['aa',    ':1?/:2?', [ 1 => 'aa', 2 => null ]],
        ['aaa',   ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',   'a/a',     null],
        ['a/aa',  'a/:2?',   [ 2 => 'aa' ]],
        ['aa/a',  ':1?/a',   [ 1 => 'aa' ]],
        ['aa/aa', ':1?/:2?', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a', null,      null],
      ],
    ],
    // d/d + d/s*2 + s/d + s/s
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        [':1?/a', [new Parameter('1', true, false, null)]],
        [':1?/aa', [new Parameter('1', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',      'a/:2?',   [ 2 => null ]],
        ['aa',     ':1?/aa',  [ 1 => null ]],
        ['aaa',    ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',    'a/a',     null],
        ['a/aa',   'a/:2?',   [ 2 => 'aa' ]],
        ['aa/a',   ':1?/a',   [ 1 => 'aa' ]],
        ['aa/aa',  ':1?/aa',  [ 1 => 'aa' ]],
        ['aa/aaa', ':1?/:2?', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',  null,      null],
      ],
    ],
    // d/d + d/s + s/d*2 + s/s
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        [':1?/a', [new Parameter('1', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['aa/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',      'a/:2?',   [ 2 => null ]],
        ['aa',     'aa/:2?',  [ 2 => null ]],
        ['aaa',    ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',    'a/a',     null],
        ['a/aa',   'a/:2?',   [ 2 => 'aa' ]],
        ['aa/a',   'aa/:2?',  [ 2 => 'a' ]],
        ['aa/aa',  'aa/:2?',  [ 2 => 'aa' ]],
        ['aaa/aa', ':1?/:2?', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',  null,      null],
      ],
    ],
    // d/d + d/s*2 + s/d*2 + s/s
    [
      'routes' => [
        [':1?/:2?', [new Parameter('1', true, false, null), new Parameter('2', true, false, null)]],
        [':1?/a', [new Parameter('1', true, false, null)]],
        [':1?/aa', [new Parameter('1', true, false, null)]],
        ['a/:2?', [new Parameter('2', true, false, null)]],
        ['aa/:2?', [new Parameter('2', true, false, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',        ':1?/:2?', [ 1 => null, 2 => null ]],
        ['a',       'a/:2?',   [ 2 => null ]],
        ['aa',      'aa/:2?',  [ 2 => null ]],
        ['aaa',     ':1?/:2?', [ 1 => 'aaa', 2 => null ]],
        ['a/a',     'a/a',     null],
        ['a/aa',    'a/:2?',   [ 2 => 'aa' ]],
        ['aa/a',    'aa/:2?',  [ 2 => 'a' ]],
        ['aa/aa',   'aa/:2?',  [ 2 => 'aa' ]],
        ['aa/aaa',  'aa/:2?',  [ 2 => 'aaa' ]],
        ['aaa/aa',  ':1?/aa',  [ 1 => 'aaa' ]],
        ['aaa/aaa', ':1?/:2?', [ 1 => 'aaa', 2 => 'aaa' ]],
        ['a/a/a',   null,      null],
      ],
    ],
    // #endregion
    // #region 1-depth star routes
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
      ],
      'tests' => [
        ['',      null, null],
        ['a',     '*1', [ 1 => 'a' ]],
        ['aa',    '*1', [ 1 => 'aa' ]],
        ['a/a',   '*1', [ 1 => 'a/a' ]],
        ['aa/a',  '*1', [ 1 => 'aa/a' ]],
        ['a/aa',  '*1', [ 1 => 'a/aa' ]],
        ['aa/aa', '*1', [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1', [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['', []],
        ['*1', [new Parameter('1', true, true, null)]],
      ],
      'tests' => [
        ['',      '',   null],
        ['a',     '*1', [ 1 => 'a' ]],
        ['aa',    '*1', [ 1 => 'aa' ]],
        ['a/a',   '*1', [ 1 => 'a/a' ]],
        ['aa/a',  '*1', [ 1 => 'aa/a' ]],
        ['a/aa',  '*1', [ 1 => 'a/aa' ]],
        ['aa/aa', '*1', [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1', [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        ['a', []],
      ],
      'tests' => [
        ['',      null, null],
        ['a',     'a',  null],
        ['aa',    '*1', [ 1 => 'aa' ]],
        ['a/a',   '*1', [ 1 => 'a/a' ]],
        ['aa/a',  '*1', [ 1 => 'aa/a' ]],
        ['a/aa',  '*1', [ 1 => 'a/aa' ]],
        ['aa/aa', '*1', [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1', [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        ['a', []],
        ['aa', []],
      ],
      'tests' => [
        ['',      null, null],
        ['a',     'a',  null],
        ['aa',    'aa', null],
        ['aaa',   '*1', [ 1 => 'aaa' ]],
        ['a/a',   '*1', [ 1 => 'a/a' ]],
        ['aa/a',  '*1', [ 1 => 'aa/a' ]],
        ['a/aa',  '*1', [ 1 => 'a/aa' ]],
        ['aa/aa', '*1', [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1', [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        ['a', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',      null,  null],
        ['a',     'a',   null],
        ['aa',    '*1',  [ 1 => 'aa' ]],
        ['aaa',   'aaa', null],
        ['aaaa',  '*1',  [ 1 => 'aaaa' ]],
        ['a/a',   '*1',  [ 1 => 'a/a' ]],
        ['aa/a',  '*1',  [ 1 => 'aa/a' ]],
        ['a/aa',  '*1',  [ 1 => 'a/aa' ]],
        ['aa/aa', '*1',  [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1',  [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        ['aa', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',      null,  null],
        ['a',     '*1',  [ 1 => 'a' ]],
        ['aa',    'aa',  null],
        ['aaa',   'aaa', null],
        ['aaaa',  '*1',  [ 1 => 'aaaa' ]],
        ['a/a',   '*1',  [ 1 => 'a/a' ]],
        ['aa/a',  '*1',  [ 1 => 'aa/a' ]],
        ['a/aa',  '*1',  [ 1 => 'a/aa' ]],
        ['aa/aa', '*1',  [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1',  [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        ['a', []],
        ['aa', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',      null,  null],
        ['a',     'a',   null],
        ['aa',    'aa',  null],
        ['aaa',   'aaa', null],
        ['aaaa',  '*1',  [ 1 => 'aaaa' ]],
        ['a/a',   '*1',  [ 1 => 'a/a' ]],
        ['aa/a',  '*1',  [ 1 => 'aa/a' ]],
        ['a/aa',  '*1',  [ 1 => 'a/aa' ]],
        ['aa/aa', '*1',  [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1',  [ 1 => 'a/a/a' ]],
      ],
    ],
    // #endregion
    // #region 1-depth star + dynamic routes
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        [':1', [new Parameter('1', false, false, null)]],
      ],
      'tests' => [
        ['',      null, null],
        ['a',     ':1', [ 1 => 'a' ]],
        ['aa',    ':1', [ 1 => 'aa' ]],
        ['a/a',   '*1', [ 1 => 'a/a' ]],
        ['aa/a',  '*1', [ 1 => 'aa/a' ]],
        ['a/aa',  '*1', [ 1 => 'a/aa' ]],
        ['aa/aa', '*1', [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1', [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        [':1', [new Parameter('1', false, false, null)]],
        ['a', []],
      ],
      'tests' => [
        ['',      null, null],
        ['a',     'a',  null],
        ['aa',    ':1', [ 1 => 'aa' ]],
        ['a/a',   '*1', [ 1 => 'a/a' ]],
        ['aa/a',  '*1', [ 1 => 'aa/a' ]],
        ['a/aa',  '*1', [ 1 => 'a/aa' ]],
        ['aa/aa', '*1', [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1', [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        [':1', [new Parameter('1', false, false, null)]],
        ['a', []],
        ['aa', []],
      ],
      'tests' => [
        ['',      null, null],
        ['a',     'a',  null],
        ['aa',    'aa', null],
        ['aaa',   ':1', [ 1 => 'aaa' ]],
        ['a/a',   '*1', [ 1 => 'a/a' ]],
        ['aa/a',  '*1', [ 1 => 'aa/a' ]],
        ['a/aa',  '*1', [ 1 => 'a/aa' ]],
        ['aa/aa', '*1', [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1', [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        [':1', [new Parameter('1', false, false, null)]],
        ['a', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',      null,  null],
        ['a',     'a',   null],
        ['aa',    ':1',  [ 1 => 'aa' ]],
        ['aaa',   'aaa', null],
        ['aaaa',  ':1',  [ 1 => 'aaaa' ]],
        ['a/a',   '*1',  [ 1 => 'a/a' ]],
        ['aa/a',  '*1',  [ 1 => 'aa/a' ]],
        ['a/aa',  '*1',  [ 1 => 'a/aa' ]],
        ['aa/aa', '*1',  [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1',  [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        [':1', [new Parameter('1', false, false, null)]],
        ['aa', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',      null,  null],
        ['a',     ':1',  [ 1 => 'a' ]],
        ['aa',    'aa',  null],
        ['aaa',   'aaa', null],
        ['aaaa',  ':1',  [ 1 => 'aaaa' ]],
        ['a/a',   '*1',  [ 1 => 'a/a' ]],
        ['aa/a',  '*1',  [ 1 => 'aa/a' ]],
        ['a/aa',  '*1',  [ 1 => 'a/aa' ]],
        ['aa/aa', '*1',  [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1',  [ 1 => 'a/a/a' ]],
      ],
    ],
    [
      'routes' => [
        ['*1', [new Parameter('1', true, true, null)]],
        [':1', [new Parameter('1', false, false, null)]],
        ['a', []],
        ['aa', []],
        ['aaa', []],
      ],
      'tests' => [
        ['',      null,  null],
        ['a',     'a',   null],
        ['aa',    'aa',  null],
        ['aaa',   'aaa', null],
        ['aaaa',  ':1',  [ 1 => 'aaaa' ]],
        ['a/a',   '*1',  [ 1 => 'a/a' ]],
        ['aa/a',  '*1',  [ 1 => 'aa/a' ]],
        ['a/aa',  '*1',  [ 1 => 'a/aa' ]],
        ['aa/aa', '*1',  [ 1 => 'aa/aa' ]],
        ['a/a/a', '*1',  [ 1 => 'a/a/a' ]],
      ],
    ],
    // #endregion
    // #region 2-depth dynamic routes
    // d/s
    [
      'routes' => [
        ['*1/a', [new Parameter('1', true, true, null)]],
      ],
      'tests' => [
        ['',       null,   null],
        ['a',      null,   null],
        ['aa',     null,   null],
        ['aaa',    null,   null],
        ['a/a',    '*1/a', [ 1 => 'a' ]],
        ['a/aa',   null,   null],
        ['aa/a',   '*1/a', [ 1 => 'aa' ]],
        ['aa/aa',  null,   null],
        ['a/a/a',  '*1/a', [ 1 => 'a/a' ]],
        ['aa/a/a', '*1/a', [ 1 => 'aa/a' ]],
        ['a/aa/a', '*1/a', [ 1 => 'a/aa' ]],
        ['a/a/aa',  null,  null],
      ],
    ],
    [
      'routes' => [
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       null,   null],
        ['a',      null,   null],
        ['aa',     null,   null],
        ['aaa',    null,   null],
        ['a/a',    'a/a',  null],
        ['a/aa',   null,   null],
        ['aa/a',   '*1/a', [ 1 => 'aa' ]],
        ['aa/aa',  null,   null],
        ['a/a/a',  '*1/a', [ 1 => 'a/a' ]],
        ['aa/a/a', '*1/a', [ 1 => 'aa/a' ]],
        ['a/aa/a', '*1/a', [ 1 => 'a/aa' ]],
        ['a/a/aa',  null,  null],
      ],
    ],
    [
      'routes' => [
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',       null,   null],
        ['a',      null,   null],
        ['aa',     null,   null],
        ['aaa',    null,   null],
        ['a/a',    'a/a',  null],
        ['a/aa',   null,   null],
        ['aa/a',   'aa/a', null],
        ['aaa/a',  '*1/a', [ 1 => 'aaa' ]],
        ['aa/aa',  null,   null],
        ['a/a/a',  '*1/a', [ 1 => 'a/a' ]],
        ['aa/a/a', '*1/a', [ 1 => 'aa/a' ]],
        ['a/aa/a', '*1/a', [ 1 => 'a/aa' ]],
        ['a/a/aa',  null,  null],
      ],
    ],
    // s/d
    [
      'routes' => [
        ['a/*2', [new Parameter('2', true, true, null)]],
      ],
      'tests' => [
        ['',       null,   null],
        ['a',      null,   null],
        ['aa',     null,   null],
        ['aaa',    null,   null],
        ['a/a',    'a/*2', [ 2 => 'a' ]],
        ['a/aa',   'a/*2', [ 2 => 'aa' ]],
        ['aa/a',   null,   null],
        ['aa/aa',  null,   null],
        ['a/a/a',  'a/*2', [ 2 => 'a/a' ]],
        ['aa/a/a', null,   null],
      ],
    ],
    [
      'routes' => [
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',       null,   null],
        ['a',      null,   null],
        ['aa',     null,   null],
        ['aaa',    null,   null],
        ['a/a',    'a/a',  null],
        ['a/aa',   'a/*2', [ 2 => 'aa' ]],
        ['aa/a',   null,   null],
        ['aa/aa',  null,   null],
        ['a/a/a',  'a/*2', [ 2 => 'a/a' ]],
        ['a/aa/a', 'a/*2', [ 2 => 'aa/a' ]],
        ['a/a/aa', 'a/*2', [ 2 => 'a/aa' ]],
        ['aa/a/a', null,   null],
      ],
    ],
    [
      'routes' => [
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',       null,   null],
        ['a',      null,   null],
        ['aa',     null,   null],
        ['aaa',    null,   null],
        ['a/a',    'a/a',  null],
        ['a/aa',   'a/aa', null],
        ['a/aaa',  'a/*2', [ 2 => 'aaa' ]],
        ['aa/a',   null,   null],
        ['aa/aa',  null,   null],
        ['a/a/a',  'a/*2', [ 2 => 'a/a' ]],
        ['a/aa/a', 'a/*2', [ 2 => 'aa/a' ]],
        ['a/a/aa', 'a/*2', [ 2 => 'a/aa' ]],
        ['aa/a/a', null,   null],
      ],
    ],
    // d/s + s/d
    [
      'routes' => [
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
      ],
      'tests' => [
        ['',        null,   null],
        ['a',       null,   null],
        ['aa',      null,   null],
        ['aaa',     null,   null],
        ['a/a',     'a/*2', [ 2 => 'a' ]],
        ['a/aa',    'a/*2', [ 2 => 'aa' ]],
        ['aa/a',    '*1/a', [ 1 => 'aa' ]],
        ['aa/aa',   null,   null],
        ['a/a/a',   'a/*2', [ 2 => 'a/a' ]],
        ['a/aa/a',  'a/*2', [ 2 => 'aa/a' ]],
        ['a/a/aa',  'a/*2', [ 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/a', [ 1 => 'aa/a' ]],
        ['aa/a/aa', null,   null],
      ],
    ],
    [
      'routes' => [
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',        null,   null],
        ['a',       null,   null],
        ['aa',      null,   null],
        ['aaa',     null,   null],
        ['a/a',     'a/a',  null],
        ['a/aa',    'a/*2', [ 2 => 'aa' ]],
        ['aa/a',    '*1/a', [ 1 => 'aa' ]],
        ['aa/aa',   null,   null],
        ['a/a/a',   'a/*2', [ 2 => 'a/a' ]],
        ['a/aa/a',  'a/*2', [ 2 => 'aa/a' ]],
        ['a/a/aa',  'a/*2', [ 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/a', [ 1 => 'aa/a' ]],
        ['aa/a/aa', null,   null],
      ],
    ],
    [
      'routes' => [
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',        null,   null],
        ['a',       null,   null],
        ['aa',      null,   null],
        ['aaa',     null,   null],
        ['a/a',     'a/a',  null],
        ['a/aa',    'a/*2', [ 2 => 'aa' ]],
        ['aa/a',    'aa/a', null],
        ['aaa/a',   '*1/a', [ 1 => 'aaa' ]],
        ['aa/aa',   null,   null],
        ['a/a/a',   'a/*2', [ 2 => 'a/a' ]],
        ['a/aa/a',  'a/*2', [ 2 => 'aa/a' ]],
        ['a/a/aa',  'a/*2', [ 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/a', [ 1 => 'aa/a' ]],
        ['aa/a/aa', null,   null],
      ],
    ],
    [
      'routes' => [
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',        null,   null],
        ['a',       null,   null],
        ['aa',      null,   null],
        ['aaa',     null,   null],
        ['a/a',     'a/a',  null],
        ['a/aa',    'a/aa', null],
        ['a/aaa',   'a/*2', [ 2 => 'aaa' ]],
        ['aa/a',    '*1/a', [ 1 => 'aa' ]],
        ['aa/aa',   null,   null],
        ['a/a/a',   'a/*2', [ 2 => 'a/a' ]],
        ['a/aa/a',  'a/*2', [ 2 => 'aa/a' ]],
        ['a/a/aa',  'a/*2', [ 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/a', [ 1 => 'aa/a' ]],
        ['aa/a/aa', null,   null],
      ],
    ],
    [
      'routes' => [
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
        ['a/aa', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',        null,   null],
        ['a',       null,   null],
        ['aa',      null,   null],
        ['aaa',     null,   null],
        ['a/a',     'a/a',  null],
        ['a/aa',    'a/aa', null],
        ['a/aaa',   'a/*2', [ 2 => 'aaa' ]],
        ['aa/a',    'aa/a', null],
        ['aaa/a',   '*1/a', [ 1 => 'aaa' ]],
        ['aa/aa',   null,   null],
        ['a/a/a',   'a/*2', [ 2 => 'a/a' ]],
        ['a/aa/a',  'a/*2', [ 2 => 'aa/a' ]],
        ['a/a/aa',  'a/*2', [ 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/a', [ 1 => 'aa/a' ]],
        ['aa/a/aa', null,   null],
      ],
    ],
    // d/d
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     '*1/*2', [ 1 => 'a', 2 => 'a' ]],
        ['a/aa',    '*1/*2', [ 1 => 'a', 2 => 'aa' ]],
        ['aa/a',    '*1/*2', [ 1 => 'aa', 2 => 'a' ]],
        ['aa/aa',   '*1/*2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a',   '*1/*2', [ 1 => 'a', 2 => 'a/a' ]],
        ['a/aa/a',  '*1/*2', [ 1 => 'a', 2 => 'aa/a' ]],
        ['a/a/aa',  '*1/*2', [ 1 => 'a', 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/*2', [ 1 => 'aa', 2 => 'a/a' ]],
        ['aa/aa/a', '*1/*2', [ 1 => 'aa', 2 => 'aa/a' ]],
        ['aa/a/aa', '*1/*2', [ 1 => 'aa', 2 => 'a/aa' ]],
      ],
    ],
    // d/d + d/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     '*1/a',  [ 1 => 'a' ]],
        ['a/aa',    '*1/*2', [ 1 => 'a', 2 => 'aa' ]],
        ['aa/a',    '*1/a',  [ 1 => 'aa' ]],
        ['aa/aa',   '*1/*2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a',   '*1/a',  [ 1 => 'a/a' ]],
        ['a/aa/a',  '*1/a',  [ 1 => 'a/aa' ]],
        ['a/a/aa',  '*1/*2', [ 1 => 'a', 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/a',  [ 1 => 'aa/a' ]],
        ['aa/aa/a', '*1/a',  [ 1 => 'aa/aa' ]],
        ['aa/a/aa', '*1/*2', [ 1 => 'aa', 2 => 'a/aa' ]],
      ],
    ],
    // d/d + d/s + s/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     'a/a',   null],
        ['a/aa',    '*1/*2', [ 1 => 'a', 2 => 'aa' ]],
        ['aa/a',    '*1/a',  [ 1 => 'aa' ]],
        ['aa/aa',   '*1/*2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a',   '*1/a',  [ 1 => 'a/a' ]],
        ['a/aa/a',  '*1/a',  [ 1 => 'a/aa' ]],
        ['a/a/aa',  '*1/*2', [ 1 => 'a', 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/a',  [ 1 => 'aa/a' ]],
        ['aa/aa/a', '*1/a',  [ 1 => 'aa/aa' ]],
        ['aa/a/aa', '*1/*2', [ 1 => 'aa', 2 => 'a/aa' ]],
      ],
    ],
    // d/d + d/s*2 + s/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['*1/aa', [new Parameter('1', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',         null,     null],
        ['a',        null,     null],
        ['aa',       null,     null],
        ['aaa',      null,     null],
        ['a/a',      'a/a',    null],
        ['a/aa',     '*1/aa',  [ 1 => 'a' ]],
        ['a/aaa',    '*1/*2',  [ 1 => 'a', 2 => 'aaa' ]],
        ['aa/a',     '*1/a',   [ 1 => 'aa' ]],
        ['aa/aa',    '*1/aa',  [ 1 => 'aa' ]],
        ['aa/aaa',   '*1/*2',  [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',    '*1/a',   [ 1 => 'a/a' ]],
        ['a/aa/a',   '*1/a',   [ 1 => 'a/aa' ]],
        ['a/a/aa',   '*1/aa',  [ 1 => 'a/a' ]],
        ['a/a/aaa',  '*1/*2',  [ 1 => 'a', 2 => 'a/aaa' ]],
        ['aa/a/a',   '*1/a',   [ 1 => 'aa/a' ]],
        ['aa/aa/a',  '*1/a',   [ 1 => 'aa/aa' ]],
        ['aa/a/aa',  '*1/aa',  [ 1 => 'aa/a' ]],
        ['aa/a/aaa', '*1/*2',  [ 1 => 'aa', 2 => 'a/aaa' ]],
      ],
    ],
    // d/d + d/s + s/s*2
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     'a/a',   null],
        ['aa/a',    'aa/a',  null],
        ['a/aa',    '*1/*2', [ 1 => 'a', 2 => 'aa' ]],
        ['aa/aa',   '*1/*2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a',   '*1/a',  [ 1 => 'a/a' ]],
        ['a/aa/a',  '*1/a',  [ 1 => 'a/aa' ]],
        ['a/a/aa',  '*1/*2', [ 1 => 'a', 2 => 'a/aa' ]],
        ['aa/a/a',  '*1/a',  [ 1 => 'aa/a' ]],
        ['aa/aa/a', '*1/a',  [ 1 => 'aa/aa' ]],
        ['aa/a/aa', '*1/*2', [ 1 => 'aa', 2 => 'a/aa' ]],
      ],
    ],
    // d/d + d/s*2 + s/s*2
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['*1/aa', [new Parameter('1', true, true, null)]],
        ['a/a', []],
        ['aa/a', []],
      ],
      'tests' => [
        ['',         null,    null],
        ['a',        null,    null],
        ['aa',       null,    null],
        ['aaa',      null,    null],
        ['a/a',      'a/a',   null],
        ['aa/a',     'aa/a',  null],
        ['a/aa',     '*1/aa', [ 1 => 'a' ]],
        ['a/aaa',    '*1/*2', [ 1 => 'a', 2 => 'aaa' ]],
        ['aa/aa',    '*1/aa', [ 1 => 'aa' ]],
        ['aa/aaa',   '*1/*2', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',    '*1/a',  [ 1 => 'a/a' ]],
        ['a/aa/a',   '*1/a',  [ 1 => 'a/aa' ]],
        ['a/a/aa',   '*1/aa', [ 1 => 'a/a' ]],
        ['a/a/aaa',  '*1/*2', [ 1 => 'a', 2 => 'a/aaa' ]],
        ['aa/a/a',   '*1/a',  [ 1 => 'aa/a' ]],
        ['aa/aa/a',  '*1/a',  [ 1 => 'aa/aa' ]],
        ['aa/a/aa',  '*1/aa', [ 1 => 'aa/a' ]],
        ['aa/a/aaa', '*1/*2', [ 1 => 'aa', 2 => 'a/aaa' ]],
      ],
    ],
    // d/d + s/d + s/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     'a/a',   null],
        ['aa/a',    '*1/*2', [ 1 => 'aa', 2 => 'a' ]],
        ['a/aa',    'a/*2',  [ 2 => 'aa' ]],
        ['aa/aa',   '*1/*2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a',   'a/*2',  [ 2 => 'a/a' ]],
        ['a/aa/a',  'a/*2',  [ 2 => 'aa/a' ]],
        ['aa/a/a',  '*1/*2', [ 1 => 'aa', 2 => 'a/a' ]],
        ['a/a/aa',  'a/*2',  [ 2 => 'a/aa' ]],
        ['a/aa/aa', 'a/*2',  [ 2 => 'aa/aa' ]],
        ['aa/a/aa', '*1/*2', [ 1 => 'aa', 2 => 'a/aa' ]],
      ],
    ],
    // d/d + s/d*2 + s/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['aa/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',         null,    null],
        ['a',        null,    null],
        ['aa',       null,    null],
        ['aaa',      null,    null],
        ['a/a',      'a/a',   null],
        ['aa/a',     'aa/*2', [ 2 => 'a' ]],
        ['aaa/a',    '*1/*2', [ 1 => 'aaa', 2 => 'a' ]],
        ['a/aa',     'a/*2',  [ 2 => 'aa' ]],
        ['aa/aa',    'aa/*2', [ 2 => 'aa' ]],
        ['aaa/aa',   '*1/*2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',    'a/*2',  [ 2 => 'a/a' ]],
        ['a/aa/a',   'a/*2',  [ 2 => 'aa/a' ]],
        ['aa/a/a',   'aa/*2', [ 2 => 'a/a' ]],
        ['aaa/a/a',  '*1/*2', [ 1 => 'aaa', 2 => 'a/a' ]],
        ['a/a/aa',   'a/*2',  [ 2 => 'a/aa' ]],
        ['a/aa/aa',  'a/*2',  [ 2 => 'aa/aa' ]],
        ['aa/a/aa',  'aa/*2', [ 2 => 'a/aa' ]],
        ['aaa/a/aa', '*1/*2', [ 1 => 'aaa', 2 => 'a/aa' ]],
      ],
    ],
    // d/d + s/d + s/s*2
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',        null,    null],
        ['a',       null,    null],
        ['aa',      null,    null],
        ['aaa',     null,    null],
        ['a/a',     'a/a',   null],
        ['a/aa',    'a/aa',  null],
        ['aa/a',    '*1/*2', [ 1 => 'aa', 2 => 'a' ]],
        ['aa/aa',   '*1/*2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a',   'a/*2',  [ 2 => 'a/a' ]],
        ['a/aa/a',  'a/*2',  [ 2 => 'aa/a' ]],
        ['aa/a/a',  '*1/*2', [ 1 => 'aa', 2 => 'a/a' ]],
        ['a/a/aa',  'a/*2',  [ 2 => 'a/aa' ]],
        ['a/aa/aa', 'a/*2',  [ 2 => 'aa/aa' ]],
        ['aa/a/aa', '*1/*2', [ 1 => 'aa', 2 => 'a/aa' ]],
      ],
    ],
    // d/d + s/d*2 + s/s*2
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['aa/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
        ['a/aa', []],
      ],
      'tests' => [
        ['',         null,    null],
        ['a',        null,    null],
        ['aa',       null,    null],
        ['aaa',      null,    null],
        ['a/a',      'a/a',   null],
        ['a/aa',     'a/aa',  null],
        ['aa/a',     'aa/*2', [ 2 => 'a' ]],
        ['aaa/a',    '*1/*2', [ 1 => 'aaa', 2 => 'a' ]],
        ['aa/aa',    'aa/*2', [ 2 => 'aa' ]],
        ['aaa/aa',   '*1/*2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',    'a/*2',  [ 2 => 'a/a' ]],
        ['a/aa/a',   'a/*2',  [ 2 => 'aa/a' ]],
        ['aa/a/a',   'aa/*2', [ 2 => 'a/a' ]],
        ['aaa/a/a',  '*1/*2', [ 1 => 'aaa', 2 => 'a/a' ]],
        ['a/a/aa',   'a/*2',  [ 2 => 'a/aa' ]],
        ['a/aa/aa',  'a/*2',  [ 2 => 'aa/aa' ]],
        ['aa/a/aa',  'aa/*2', [ 2 => 'a/aa' ]],
        ['aaa/a/aa', '*1/*2', [ 1 => 'aaa', 2 => 'a/aa' ]],
      ],
    ],
    // d/d + d/s + s/d + s/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',         null,    null],
        ['a',        null,    null],
        ['aa',       null,    null],
        ['aaa',      null,    null],
        ['a/a',      'a/a',   null],
        ['aa/a',     '*1/a',  [ 1 => 'aa' ]],
        ['a/aa',     'a/*2',  [ 2 => 'aa' ]],
        ['aa/aa',    '*1/*2', [ 1 => 'aa', 2 => 'aa' ]],
        ['a/a/a',    'a/*2',  [ 2 => 'a/a' ]],
        ['aa/a/a',   '*1/a',  [ 1 => 'aa/a' ]],
        ['a/aa/a',   'a/*2',  [ 2 => 'aa/a' ]],
        ['aa/aa/a',  '*1/a',  [ 1 => 'aa/aa' ]],
        ['a/a/aa',   'a/*2',  [ 2 => 'a/aa' ]],
        ['aa/a/aa',  '*1/*2', [ 1 => 'aa', 2 => 'a/aa' ]],
        ['a/aa/aa',  'a/*2',  [ 2 => 'aa/aa' ]],
        ['aa/aa/aa', '*1/*2', [ 1 => 'aa', 2 => 'aa/aa' ]],
      ],
    ],
    // d/d + d/s*2 + s/d + s/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['*1/aa', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',          null,    null],
        ['a',         null,    null],
        ['aa',        null,    null],
        ['aaa',       null,    null],
        ['a/a',       'a/a',   null],
        ['aa/a',      '*1/a',  [ 1 => 'aa' ]],
        ['a/aa',      'a/*2',  [ 2 => 'aa' ]],
        ['aa/aa',     '*1/aa', [ 1 => 'aa' ]],
        ['aa/aaa',    '*1/*2', [ 1 => 'aa', 2 => 'aaa' ]],
        ['a/a/a',     'a/*2',  [ 2 => 'a/a' ]],
        ['aa/a/a',    '*1/a',  [ 1 => 'aa/a' ]],
        ['a/aa/a',    'a/*2',  [ 2 => 'aa/a' ]],
        ['aa/aa/a',   '*1/a',  [ 1 => 'aa/aa' ]],
        ['a/a/aa',    'a/*2',  [ 2 => 'a/aa' ]],
        ['a/aa/aa',   'a/*2',  [ 2 => 'aa/aa' ]],
        ['aa/a/aa',   '*1/aa', [ 1 => 'aa/a' ]],
        ['aa/a/aaa',  '*1/*2', [ 1 => 'aa', 2 => 'a/aaa' ]],
        ['aa/aa/aa',  '*1/aa', [ 1 => 'aa/aa' ]],
        ['aa/aa/aaa', '*1/*2', [ 1 => 'aa', 2 => 'aa/aaa' ]],
      ],
    ],
    // d/d + d/s + s/d*2 + s/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['aa/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',          null,    null],
        ['a',         null,    null],
        ['aa',        null,    null],
        ['aaa',       null,    null],
        ['a/a',       'a/a',   null],
        ['aa/a',      'aa/*2', [ 2 => 'a' ]],
        ['aaa/a',     '*1/a',  [ 1 => 'aaa' ]],
        ['a/aa',      'a/*2',  [ 2 => 'aa' ]],
        ['aa/aa',     'aa/*2', [ 2 => 'aa' ]],
        ['aaa/aa',    '*1/*2', [ 1 => 'aaa', 2 => 'aa' ]],
        ['a/a/a',     'a/*2',  [ 2 => 'a/a' ]],
        ['aa/a/a',    'aa/*2', [ 2 => 'a/a' ]],
        ['aaa/a/a',   '*1/a',  [ 1 => 'aaa/a' ]],
        ['a/aa/a',    'a/*2',  [ 2 => 'aa/a' ]],
        ['aa/aa/a',   'aa/*2', [ 2 => 'aa/a' ]],
        ['aaa/aa/a',  '*1/a',  [ 1 => 'aaa/aa' ]],
        ['a/a/aa',    'a/*2',  [ 2 => 'a/aa' ]],
        ['a/aa/aa',   'a/*2',  [ 2 => 'aa/aa' ]],
        ['aa/a/aa',   'aa/*2', [ 2 => 'a/aa' ]],
        ['aaa/a/aa',  '*1/*2', [ 1 => 'aaa', 2 => 'a/aa' ]],
        ['aa/aa/aa',  'aa/*2', [ 2 => 'aa/aa' ]],
        ['aaa/aa/aa', '*1/*2', [ 1 => 'aaa', 2 => 'aa/aa' ]],
      ],
    ],
    // d/d + d/s*2 + s/d*2 + s/s
    [
      'routes' => [
        ['*1/*2', [new Parameter('1', true, true, null), new Parameter('2', true, true, null)]],
        ['*1/a', [new Parameter('1', true, true, null)]],
        ['*1/aa', [new Parameter('1', true, true, null)]],
        ['a/*2', [new Parameter('2', true, true, null)]],
        ['aa/*2', [new Parameter('2', true, true, null)]],
        ['a/a', []],
      ],
      'tests' => [
        ['',           null,    null],
        ['a',          null,    null],
        ['aa',         null,    null],
        ['aaa',        null,    null],
        ['a/a',        'a/a',   null],
        ['aa/a',       'aa/*2', [ 2 => 'a' ]],
        ['aaa/a',      '*1/a',  [ 1 => 'aaa' ]],
        ['a/aa',       'a/*2',  [ 2 => 'aa' ]],
        ['aa/aa',      'aa/*2', [ 2 => 'aa' ]],
        ['aaa/aa',     '*1/aa', [ 1 => 'aaa' ]],
        ['aaa/aaa',    '*1/*2', [ 1 => 'aaa', 2 => 'aaa' ]],
        ['a/a/a',      'a/*2',  [ 2 => 'a/a' ]],
        ['aa/a/a',     'aa/*2', [ 2 => 'a/a' ]],
        ['aaa/a/a',    '*1/a',  [ 1 => 'aaa/a' ]],
        ['a/aa/a',     'a/*2',  [ 2 => 'aa/a' ]],
        ['aa/aa/a',    'aa/*2', [ 2 => 'aa/a' ]],
        ['aaa/aa/a',   '*1/a',  [ 1 => 'aaa/aa' ]],
        ['a/a/aa',     'a/*2',  [ 2 => 'a/aa' ]],
        ['a/aa/aa',    'a/*2',  [ 2 => 'aa/aa' ]],
        ['aa/a/aa',    'aa/*2', [ 2 => 'a/aa' ]],
        ['aaa/a/aa',   '*1/aa', [ 1 => 'aaa/a' ]],
        ['aaa/a/aaa',  '*1/*2', [ 1 => 'aaa', 2 => 'a/aaa' ]],
        ['aa/aa/aa',   'aa/*2', [ 2 => 'aa/aa' ]],
        ['aaa/aa/aa',  '*1/aa', [ 1 => 'aaa/aa' ]],
        ['aaa/aa/aaa', '*1/*2', [ 1 => 'aaa', 2 => 'aa/aaa' ]],
      ],
    ],
    // #endregion
    // #region complex combinations
    // TODO(fkleuver): this is not done yet. Plenty of edge cases still to be added (esp. with dynamic vs optional dynamic with star segments, etc)
    [
      'routes' => [
        ['a', []],
        ['a/a', []],
        ['a/a/a', []],
        ['a/a/aa', []],
        ['a/a/:3', [new Parameter('3', false, false, null)]],
        ['a/a/:3?/a', [new Parameter('3', true, false, null)]],
        ['a/a/:3?/aa', [new Parameter('3', true, false, null)]],
        ['a/aa', []],
        ['a/aa/a', []],
        ['a/aa/aa', []],
        ['a/aa/:3', [new Parameter('3', false, false, null)]],
        ['a/aa/:3?/a', [new Parameter('3', true, false, null)]],
        ['a/aa/:3?/aa', [new Parameter('3', true, false, null)]],
        ['a/:2', [new Parameter('2', false, false, null)]],
        ['a/:2/a', [new Parameter('2', false, false, null)]],
        ['a/:2/aa', [new Parameter('2', false, false, null)]],
        ['a/:2/:3', [new Parameter('2', false, false, null), new Parameter('3', false, false, null)]],
        ['a/:2/:3?/a', [new Parameter('2', false, false, null), new Parameter('3', true, false, null)]],
        ['a/:2/:3?/aa', [new Parameter('2', false, false, null), new Parameter('3', true, false, null)]],
        ['aa', []],
        ['aa/a', []],
        ['aa/a/a', []],
        ['aa/a/aa', []],
        ['aa/a/:3', [new Parameter('3', false, false, null)]],
        ['aa/a/:3?/a', [new Parameter('3', true, false, null)]],
        ['aa/a/:3?/aa', [new Parameter('3', true, false, null)]],
        ['aa/aa', []],
        ['aa/aa/a', []],
        ['aa/aa/aa', []],
        ['aa/aa/:3', [new Parameter('3', false, false, null)]],
        ['aa/aa/:3?/a', [new Parameter('3', true, false, null)]],
        ['aa/aa/:3?/aa', [new Parameter('3', true, false, null)]],
        ['aa/:2', [new Parameter('2', false, false, null)]],
        ['aa/:2/a', [new Parameter('2', false, false, null)]],
        ['aa/:2/aa', [new Parameter('2', false, false, null)]],
        ['aa/:2/:3', [new Parameter('2', false, false, null), new Parameter('3', false, false, null)]],
        ['aa/:2/:3?/a', [new Parameter('2', false, false, null), new Parameter('3', true, false, null)]],
        ['aa/:2/:3?/aa', [new Parameter('2', false, false, null), new Parameter('3', true, false, null)]],
        [':1', [new Parameter('1', false, false, null)]],
        [':1/a', [new Parameter('1', false, false, null)]],
        [':1/a/a', [new Parameter('1', false, false, null)]],
        [':1/a/aa', [new Parameter('1', false, false, null)]],
        [':1/a/:3', [new Parameter('1', false, false, null), new Parameter('3', false, false, null)]],
        [':1/a/:3?/a', [new Parameter('1', false, false, null), new Parameter('3', true, false, null)]],
        [':1/a/:3?/aa', [new Parameter('1', false, false, null), new Parameter('3', true, false, null)]],
        [':1/aa', [new Parameter('1', false, false, null)]],
        [':1/aa/a', [new Parameter('1', false, false, null)]],
        [':1/aa/aa', [new Parameter('1', false, false, null)]],
        [':1/aa/:3', [new Parameter('1', false, false, null), new Parameter('3', false, false, null)]],
        [':1/aa/:3?/a', [new Parameter('1', false, false, null), new Parameter('3', true, false, null)]],
        [':1/aa/:3?/aa', [new Parameter('1', false, false, null), new Parameter('3', true, false, null)]],
        [':1/:2', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/:2/a', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/:2/aa', [new Parameter('1', false, false, null), new Parameter('2', false, false, null)]],
        [':1/:2/:3', [new Parameter('1', false, false, null), new Parameter('2', false, false, null), new Parameter('3', false, false, null)]],
        [':1/:2/:3?/a', [new Parameter('1', false, false, null), new Parameter('2', false, false, null), new Parameter('3', true, false, null)]],
        [':1/:2/:3?/aa', [new Parameter('1', false, false, null), new Parameter('2', false, false, null), new Parameter('3', true, false, null)]],
      ],
      'tests' => [
        ['a',              'a',            null],
        ['a/a',            'a/a',          null],
        ['a/a/a',          'a/a/:3?/a',    [ 3 => null ]],
        ['a/a/aa',         'a/a/:3?/aa',   [ 3 => null ]],
        ['a/a/aaa',        'a/a/:3',       [ 3 => 'aaa' ]],
        ['a/a/aaa/a',      'a/a/:3?/a',    [ 3 => 'aaa' ]],
        ['a/a/aaa/aa',     'a/a/:3?/aa',   [ 3 => 'aaa' ]],
        ['a/aa',           'a/aa',         null],
        ['a/aa/a',         'a/aa/:3?/a',   [ 3 => null ]],
        ['a/aa/aa',        'a/aa/:3?/aa',  [ 3 => null ]],
        ['a/aa/aaa',       'a/aa/:3',      [ 3 => 'aaa' ]],
        ['a/aa/aaa/a',     'a/aa/:3?/a',   [ 3 => 'aaa' ]],
        ['a/aa/aaa/aa',    'a/aa/:3?/aa',  [ 3 => 'aaa' ]],
        ['a/aaa',          'a/:2',         [ 2 => 'aaa' ]],
        ['a/aaa/a',        'a/:2/:3?/a',   [ 2 => 'aaa', 3 => null ]],
        ['a/aaa/aa',       'a/:2/:3?/aa',  [ 2 => 'aaa', 3 => null ]],
        ['a/aaa/aaa',      'a/:2/:3',      [ 2 => 'aaa', 3 => 'aaa' ]],
        ['a/aaa/aaa/a',    'a/:2/:3?/a',   [ 2 => 'aaa', 3 => 'aaa' ]],
        ['a/aaa/aaa/aa',   'a/:2/:3?/aa',  [ 2 => 'aaa', 3 => 'aaa' ]],
        ['aa',             'aa',           null],
        ['aa/a',           'aa/a',         null],
        ['aa/a/a',         'aa/a/:3?/a',   [ 3 => null ]],
        ['aa/a/aa',        'aa/a/:3?/aa',  [ 3 => null ]],
        ['aa/a/aaa',       'aa/a/:3',      [ 3 => 'aaa' ]],
        ['aa/a/aaa/a',     'aa/a/:3?/a',   [ 3 => 'aaa' ]],
        ['aa/a/aaa/aa',    'aa/a/:3?/aa',  [ 3 => 'aaa' ]],
        ['aa/aa',          'aa/aa',        null],
        ['aa/aa/a',        'aa/aa/:3?/a',  [ 3 => null ]],
        ['aa/aa/aa',       'aa/aa/:3?/aa', [ 3 => null ]],
        ['aa/aa/aaa',      'aa/aa/:3',     [ 3 => 'aaa' ]],
        ['aa/aa/aaa/a',    'aa/aa/:3?/a',  [ 3 => 'aaa' ]],
        ['aa/aa/aaa/aa',   'aa/aa/:3?/aa', [ 3 => 'aaa' ]],
        ['aa/aaa',         'aa/:2',        [ 2 => 'aaa' ]],
        ['aa/aaa/a',       'aa/:2/:3?/a',  [ 2 => 'aaa', 3 => null ]],
        ['aa/aaa/aa',      'aa/:2/:3?/aa', [ 2 => 'aaa', 3 => null ]],
        ['aa/aaa/aaa',     'aa/:2/:3',     [ 2 => 'aaa', 3 => 'aaa' ]],
        ['aa/aaa/aaa/a',   'aa/:2/:3?/a',  [ 2 => 'aaa', 3 => 'aaa' ]],
        ['aa/aaa/aaa/aa',  'aa/:2/:3?/aa', [ 2 => 'aaa', 3 => 'aaa' ]],
        ['aaa',            ':1',           [ 1 => 'aaa' ]],
        ['aaa/a',          ':1/a',         [ 1 => 'aaa' ]],
        ['aaa/a/a',        ':1/a/:3?/a',   [ 1 => 'aaa', 3 => null ]],
        ['aaa/a/aa',       ':1/a/:3?/aa',  [ 1 => 'aaa', 3 => null ]],
        ['aaa/a/aaa',      ':1/a/:3',      [ 1 => 'aaa', 3 => 'aaa' ]],
        ['aaa/a/aaa/a',    ':1/a/:3?/a',   [ 1 => 'aaa', 3 => 'aaa' ]],
        ['aaa/a/aaa/aa',   ':1/a/:3?/aa',  [ 1 => 'aaa', 3 => 'aaa' ]],
        ['aaa/aa',         ':1/aa',        [ 1 => 'aaa' ]],
        ['aaa/aa/a',       ':1/aa/:3?/a',  [ 1 => 'aaa', 3 => null ]],
        ['aaa/aa/aa',      ':1/aa/:3?/aa', [ 1 => 'aaa', 3 => null ]],
        ['aaa/aa/aaa',     ':1/aa/:3',     [ 1 => 'aaa', 3 => 'aaa' ]],
        ['aaa/aa/aaa/a',   ':1/aa/:3?/a',  [ 1 => 'aaa', 3 => 'aaa' ]],
        ['aaa/aa/aaa/aa',  ':1/aa/:3?/aa', [ 1 => 'aaa', 3 => 'aaa' ]],
        ['aaa/aaa',        ':1/:2',        [ 1 => 'aaa', 2 => 'aaa' ]],
        ['aaa/aaa/a',      ':1/:2/:3?/a',  [ 1 => 'aaa', 2 => 'aaa', 3 => null ]],
        ['aaa/aaa/aa',     ':1/:2/:3?/aa', [ 1 => 'aaa', 2 => 'aaa', 3 => null ]],
        ['aaa/aaa/aaa',    ':1/:2/:3',     [ 1 => 'aaa', 2 => 'aaa', 3 => 'aaa' ]],
        ['aaa/aaa/aaa/a',  ':1/:2/:3?/a',  [ 1 => 'aaa', 2 => 'aaa', 3 => 'aaa' ]],
        ['aaa/aaa/aaa/aa', ':1/:2/:3?/aa', [ 1 => 'aaa', 2 => 'aaa', 3 => 'aaa' ]],
      ],
    ],
    // #endregion
        ];
    }

    /** @return iterable<string, array{0: bool, 1: bool, 2: bool, 3: array, 4: string, 5: ?string, 6: ?array}> */
    public static function cases(): iterable
    {
        foreach (self::specs() as $i => $spec) {
            foreach ($spec['tests'] as $j => [$path, $match, $params]) {
                foreach ([true, false] as $leading) {
                    foreach ([true, false] as $trailing) {
                        foreach ([true, false] as $reverse) {
                            $name = "spec#{$i}/test#{$j}"
                                . ($leading ? '/lead' : '')
                                . ($trailing ? '/trail' : '')
                                . ($reverse ? '/rev' : '')
                                . " [$path => " . var_export($match, true) . ']';
                            yield $name => [$leading, $trailing, $reverse, $spec['routes'], $path, $match, $params];
                        }
                    }
                }
            }
        }
    }

    #[Test]
    #[DataProvider('cases')]
    public function recognize(
        bool $hasLeadingSlash,
        bool $hasTrailingSlash,
        bool $reverseAdd,
        array $routes,
        string $path,
        ?string $match,
        ?array $params,
    ): void {
        $routes = $reverseAdd ? array_reverse($routes) : $routes;
        $sut = new RouteRecognizer();
        foreach ($routes as [$route]) {
            $sut->add(['path' => $route, 'handler' => null]);
        }

        if ($match === null) {
            $this->assertNull($sut->recognize($path));
            return;
        }

        $input = ($hasLeadingSlash ? '/' : '') . $path . ($hasTrailingSlash ? '/' : '');
        $actual1 = $sut->recognize($input);
        $actual2 = $sut->recognize($input);

        $this->assertNotNull($actual1, "expected '$input' to match '$match'");
        $this->assertSame(
            array_map(fn ($r) => [$r->path, $r->params, $r->endpoint->route->path], $actual1),
            array_map(fn ($r) => [$r->path, $r->params, $r->endpoint->route->path], $actual2),
            'consecutive calls should return the same result',
        );

        // the last recognized route corresponds to the spec's expected pattern
        $last = $actual1[count($actual1) - 1];
        $this->assertSame($match, $last->endpoint->route->path);
        $this->assertSame($params ?? [], $last->params);
    }

    #[Test]
    #[DataProvider('clashCases')]
    public function throws_on_clashing_patterns(string $route1, string $route2): void
    {
        $sut = new RouteRecognizer();
        $sut->add(['path' => $route1, 'handler' => null]);
        try {
            $sut->add(['path' => $route2, 'handler' => null]);
        } catch (\Throwable) {
            // first add may already throw; the duplicate must always throw
        }
        // TS asserts only that something throws (the string arg in
        // assert.throws is the failure message, not an expectation)
        $this->expectException(\RuntimeException::class);
        $sut->add(['path' => $route2, 'handler' => null]);
    }

    /** @return list<array{0: string, 1: string}> */
    public static function clashCases(): array
    {
        return [
            ['', '?:1'],
            ['?:1', ''],
            ['a', 'a'],
            [':1', ':2'],
            ['*1', '*2'],
        ];
    }

    #[Test]
    public function recognize_cache_is_bounded(): void
    {
        $sut = new RouteRecognizer();
        $sut->add(['path' => 'a/:x', 'handler' => null]);
        // >512 distinct dynamic paths: every miss is cached, so an
        // unbounded cache would grow past 512 entries
        for ($i = 0; $i < 600; $i++) {
            $result = $sut->recognize("a/{$i}");
            $this->assertNotNull($result);
            $this->assertSame(['x' => (string) $i], $result[0]->params);
        }
        $cache = new \ReflectionProperty(RouteRecognizer::class, 'cache');
        $this->assertLessThanOrEqual(512, count($cache->getValue($sut)));
    }
}
