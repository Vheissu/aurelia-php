<?php

declare(strict_types=1);

namespace Aurelia\Runtime\Tests;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Operators;
use Aurelia\Runtime\RuntimeException;
use Aurelia\Runtime\Scope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The PHP expression semantics: truthiness, `+`,
 * `==`/`===`, arithmetic incl. DivisionByZeroError, stringification,
 * typeof/in/instanceof, member access, Elvis, no JS globals.
 */
class PhpSemanticsTest extends TestCase
{
    private ExpressionParser $parser;

    protected function setUp(): void
    {
        $this->parser = new ExpressionParser();
    }

    private function eval(string $expr, array $ctx = []): mixed
    {
        return Ast::evaluate($this->parser->parse($expr, ExpressionType::IsProperty), Scope::create($ctx));
    }

    private function evalTpl(string $tpl, array $ctx = []): mixed
    {
        return Ast::evaluate($this->parser->parse($tpl, ExpressionType::Interpolation), Scope::create($ctx));
    }

    // ---- truthiness ---------------------------------------------------------

    /**
     * @return iterable<string, array{0: mixed, 1: bool}>
     */
    public static function truthyCases(): iterable
    {
        yield 'false' => [false, false];
        yield 'zero' => [0, false];
        yield 'zero float' => [0.0, false];
        yield 'neg zero' => [-0.0, false];
        yield 'empty string' => ['', false];
        yield 'zero string is falsy (PHP)' => ['0', false];
        yield 'null' => [null, false];
        yield 'empty array is falsy (PHP)' => [[], false];
        yield 'one' => [1, true];
        yield 'string' => ['x', true];
        yield 'NAN is truthy (PHP float)' => [NAN, true];
        yield 'object is truthy' => [new \stdClass(), true];
    }

    #[DataProvider('truthyCases')]
    #[Test]
    public function truthiness(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, Operators::truthy($value));
    }

    // ---- && / || / ?: -------------------------------------------------------

    /**
     * @return iterable<string, array{0: string, 1: mixed}>
     */
    public static function logicalCases(): iterable
    {
        yield '&& returns bool true' => ['1 && "x"', true];
        yield '&& returns bool false' => ['0 && "x"', false];
        yield '|| returns bool true' => ['"x" || 0', true];
        yield '|| returns bool false' => ['0 || ""', false];
        yield '&& never returns the operand' => ['"a" && "b"', true];
        yield '|| never returns the operand' => ['"a" || "b"', true];
        yield 'empty array &&' => ['[] && true', false];
        yield 'zero string &&' => ['"0" && true', false];
    }

    #[DataProvider('logicalCases')]
    #[Test]
    public function logicalOpsReturnBool(string $expr, mixed $expected): void
    {
        $this->assertSame($expected, $this->eval($expr));
    }

    /**
     * @return iterable<string, array{0: string, 1: mixed}>
     */
    public static function elvisCases(): iterable
    {
        yield 'truthy string' => ['"x" ?: "d"', 'x'];
        yield 'empty string falls through' => ['"" ?: "d"', 'd'];
        yield 'zero falls through' => ['0 ?: "d"', 'd'];
        yield 'zero string falls through' => ['"0" ?: "d"', 'd'];
        yield 'null falls through' => ['null ?: "d"', 'd'];
        yield 'empty array falls through' => ['[] ?: "d"', 'd'];
        yield 'non-empty array keeps' => ['[1] ?: "d"', [1]];
        yield 'missing member falls through' => ['obj.missing ?: "d"', 'd'];
        yield 'nonzero int' => ['42 ?: 0', 42];
        yield 'unlike ?? it falls through on falsy not just null' => ['0 ?: "d"', 'd'];
    }

    #[DataProvider('elvisCases')]
    #[Test]
    public function elvisOperator(string $expr, mixed $expected, array $ctx = ['obj' => []]): void
    {
        $this->assertSame($expected, $this->eval($expr, $ctx));
    }

    #[Test]
    public function elvisVsNullCoalescing(): void
    {
        // `a ?: b` is truthiness, `a ?? b` is null-ish: 0 ?? 'd' stays 0
        $this->assertSame(0, $this->eval('n ?? "d"', ['n' => 0]));
        $this->assertSame('d', $this->eval('n ?: "d"', ['n' => 0]));
    }

    // ---- == / === -----------------------------------------------------------

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function equalityCases(): iterable
    {
        yield 'int == numeric string' => ['1 == "1"', true];
        yield 'zero == empty string is false (PHP8)' => ['0 == ""', false];
        yield 'null == empty string' => ['null == ""', true];
        yield 'null == zero' => ['null == 0', true];
        yield 'null == empty array' => ['null == []', true];
        yield 'non-numeric string == 0 is false (PHP8)' => ['"abc" == 0', false];
        yield 'empty array == false' => ['[] == false', true];
        yield 'int == bool' => ['1 == true', true];
        yield 'numeric string forms' => ['"1" == "01"', true];
        yield 'scientific' => ['10 == "1e1"', true];
        yield 'array vs array' => ['[] == []', true];
        yield 'string mismatch' => ['"a" == "b"', false];
        yield 'int !== string' => ['1 !== "1"', true];
        yield 'int === int' => ['1 === 1', true];
        yield 'int === float is false' => ['1 === 1.0', false];
        yield 'null !== false' => ['null !== false', true];
        yield 'array === array same content' => ['[] === []', true];
        yield 'bool === bool' => ['true === true', true];
    }

    #[DataProvider('equalityCases')]
    #[Test]
    public function equality(string $expr, bool $expected): void
    {
        $this->assertSame($expected, $this->eval($expr));
    }

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function relationalCases(): iterable
    {
        yield 'int lt' => ['1 < 2', true];
        yield 'string lt' => ['"a" < "b"', true];
        yield 'int vs numeric string compares numerically' => ['10 < "9"', false];
        yield 'numeric strings compare numerically' => ['"10" < "9"', false];
        yield 'non-numeric strings compare lexically' => ['"a10" < "a9"', true];
        yield 'lte equal' => ['2 <= 2', true];
        yield 'gt' => ['3 > 2', true];
        yield 'gte' => ['3 >= 4', false];
    }

    #[DataProvider('relationalCases')]
    #[Test]
    public function relational(string $expr, bool $expected): void
    {
        $this->assertSame($expected, $this->eval($expr));
    }

    // ---- + ------------------------------------------------------------------

    /**
     * @return iterable<string, array{0: string, 1: mixed}>
     */
    public static function plusCases(): iterable
    {
        yield 'int + int' => ['1 + 2', 3];
        yield 'numeric strings add' => ['"1" + "2"', 3];
        yield 'int + numeric string' => ['1 + "2"', 3];
        yield 'float + numeric string' => ['1.5 + "2.5"', 4.0];
        yield 'non-numeric strings concat' => ['"a" + "b"', 'ab'];
        yield 'int + non-numeric string concats' => ['1 + "a"', '1a'];
        yield 'non-numeric string + int concats' => ['"a" + 1', 'a1'];
        yield 'name join pattern' => ['first + " " + last', 'John Smith'];
        yield 'list union keeps left values' => ['[1, 2] + [3]', [1, 2]];
        yield 'list union appends missing keys' => ['[1] + [9, 8]', [1, 8]];
        yield 'assoc union' => ['a + b', ['x' => 1, 'y' => 2]];
    }

    #[DataProvider('plusCases')]
    #[Test]
    public function plusOperator(string $expr, mixed $expected, array $ctx = [
        'first' => 'John', 'last' => 'Smith',
        'a' => ['x' => 1], 'b' => ['y' => 2],
    ]): void {
        $this->assertSame($expected, $this->eval($expr, $ctx));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function plusErrorCases(): iterable
    {
        yield 'array + int' => ['a + 2'];
        yield 'int + array' => ['2 + a'];
        yield 'null + int' => ['null + 1'];
        yield 'bool + int' => ['true + 1'];
        yield 'object + int' => ['o + 1'];
    }

    #[DataProvider('plusErrorCases')]
    #[Test]
    public function plusOnInvalidOperandsThrows(string $expr): void
    {
        $this->expectException(RuntimeException::class);
        $this->eval($expr, ['a' => [1], 'o' => new \stdClass()]);
    }

    // ---- arithmetic ---------------------------------------------------------

    #[Test]
    public function arithmeticFollowsPhp(): void
    {
        $this->assertSame(7, $this->eval('10 - 3'));
        $this->assertSame(7, $this->eval('"10" - 3'));
        $this->assertSame(10.0, $this->eval('2.5 * 4'));
        $this->assertSame(3.5, $this->eval('7 / 2'));
        $this->assertSame(1, $this->eval('7 % 3'));
        $this->assertSame(1024, $this->eval('2 ** 10'));
        $this->assertSame(2, $this->eval('10 % 4'));
    }

    #[Test]
    public function divisionByZeroSurfaces(): void
    {
        $this->expectException(\DivisionByZeroError::class);
        $this->eval('1 / 0');
    }

    #[Test]
    public function moduloByZeroSurfaces(): void
    {
        $this->expectException(\DivisionByZeroError::class);
        $this->eval('1 % 0');
    }

    // ---- stringification ----------------------------------------------------

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function stringifyCases(): iterable
    {
        yield 'null' => ['"${x}"', ''];
        yield 'true' => ['"${t}"', '1'];
        yield 'false' => ['"${f}"', ''];
        yield 'int' => ['"${i}"', '5'];
        yield 'float PHP style' => ['"${fl}"', '0.3'];
        yield 'neg zero' => ['"${nz}"', '-0'];
        yield 'big float scientific (PHP)' => ['"${big}"', '1.0E+21'];
        yield 'small float scientific (PHP)' => ['"${small}"', '1.0E-7'];
        yield 'string' => ['"${s}"', 'hello'];
        yield 'Stringable' => ['"${sb}"', 'str!'];
        yield 'BackedEnum value' => ['"${be}"', 'ok'];
        yield 'UnitEnum name' => ['"${ue}"', 'Ready'];
    }

    #[DataProvider('stringifyCases')]
    #[Test]
    public function interpolationStringifiesPhpStyle(string $tpl, string $expected): void
    {
        $tpl = trim($tpl, '"');
        $ctx = [
            'x' => null, 't' => true, 'f' => false, 'i' => 5, 'fl' => 0.1 + 0.2,
            'nz' => -0.0, 'big' => 1e21, 'small' => 1e-7, 's' => 'hello',
            'sb' => new class implements \Stringable {
                public function __toString(): string
                {
                    return 'str!';
                }
            },
            'be' => PhpSemanticsBacked::Ok,
            'ue' => PhpSemanticsUnit::Ready,
        ];
        $this->assertSame($expected, $this->evalTpl($tpl, $ctx));
    }

    #[Test]
    public function stringifyDateTimeSuggestsDateConverter(): void
    {
        try {
            $this->evalTpl('${d}', ['d' => new \DateTimeImmutable('2024-01-15')]);
            $this->fail('expected RuntimeException');
        } catch (RuntimeException $ex) {
            $this->assertStringContainsString('date', $ex->getMessage());
        }
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function notStringableCases(): iterable
    {
        yield 'array' => [[1, 2]];
        yield 'plain object' => [new \stdClass()];
        yield 'closure' => [static fn (): int => 1];
    }

    #[DataProvider('notStringableCases')]
    #[Test]
    public function stringifyNonScalarsThrows(mixed $value): void
    {
        $this->expectException(RuntimeException::class);
        Operators::stringify($value, 'x');
    }

    // ---- typeof / in / instanceof -------------------------------------------

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function typeofCases(): iterable
    {
        yield 'int' => ['typeof i', 'int'];
        yield 'float' => ['typeof f', 'float'];
        yield 'string' => ['typeof s', 'string'];
        yield 'bool' => ['typeof b', 'bool'];
        yield 'null' => ['typeof n', 'null'];
        yield 'array' => ['typeof a', 'array'];
        yield 'object class name' => ['typeof o', 'stdClass'];
        yield 'closure' => ['typeof c', 'Closure'];
        yield 'missing is null' => ['typeof missing', 'null'];
    }

    #[DataProvider('typeofCases')]
    #[Test]
    public function typeofOperator(string $expr, string $expected): void
    {
        $ctx = [
            'i' => 1, 'f' => 1.5, 's' => 'x', 'b' => true, 'n' => null,
            'a' => [1], 'o' => new \stdClass(), 'c' => static fn (): int => 1,
        ];
        $this->assertSame($expected, $this->eval($expr, $ctx));
    }

    #[Test]
    public function inOperator(): void
    {
        $ctx = ['arr' => ['k' => 1, 0 => 'x'], 'obj' => new VisibilityStrict()];
        $this->assertTrue($this->eval('"k" in arr', $ctx));
        $this->assertTrue($this->eval('0 in arr', $ctx));
        $this->assertFalse($this->eval('"x" in arr', $ctx));
        $this->assertTrue($this->eval('"name" in obj', $ctx));
        $this->assertTrue($this->eval('"shout" in obj', $ctx));
        $this->assertFalse($this->eval('"secret" in obj', $ctx));
        $this->assertFalse($this->eval('"k" in null'));
        $this->assertFalse($this->eval('"k" in "str"'));
    }

    #[Test]
    public function instanceofOperator(): void
    {
        $ctx = [
            'd' => new \DateTimeImmutable(),
            'cls' => 'DateTimeInterface',
            'notCls' => 42,
        ];
        $this->assertTrue($this->eval('d instanceof cls', $ctx));
        $this->assertTrue($this->eval("d instanceof 'DateTimeImmutable'", $ctx));
        $this->assertTrue($this->eval("d instanceof 'DateTimeInterface'", $ctx));
        $this->assertFalse($this->eval("d instanceof 'stdClass'", $ctx));
        $this->assertFalse($this->eval('d instanceof notCls', $ctx));
        $this->assertFalse($this->eval("1 instanceof 'DateTimeInterface'", $ctx));
        $this->assertFalse($this->eval("d instanceof 'NoSuchClassName'", $ctx));
    }

    // ---- member access ------------------------------------------------------

    #[Test]
    public function missingMemberIsNullNotError(): void
    {
        $ctx = ['o' => new \stdClass(), 'a' => ['x' => 1], 's' => 'str', 'n' => null];
        $this->assertNull($this->eval('o.missing', $ctx));
        $this->assertNull($this->eval('a.missing', $ctx));
        $this->assertNull($this->eval('s.missing', $ctx));
        $this->assertNull($this->eval('n.anything', $ctx));
        $this->assertNull($this->eval('missing.deeper.deepest', $ctx));
    }

    #[Test]
    public function privatePropertyAccessThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->eval('o.secret', ['o' => new VisibilityStrict()]);
    }

    #[Test]
    public function privateMethodAccessThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->eval('o.hidden()', ['o' => new VisibilityStrict()]);
    }

    #[Test]
    public function publicMembersStillWork(): void
    {
        $o = new VisibilityStrict();
        $ctx = ['o' => $o];
        $this->assertSame('pub', $this->eval('o.name', $ctx));
        $this->assertSame('ro', $this->eval('o.readonlyProp', $ctx));
        $this->assertSame('shout!', $this->eval('o.shout()', $ctx));
        $this->assertSame('hi-static', $this->eval('o.greetStatic()', $ctx));
    }

    #[Test]
    public function magicMembersWork(): void
    {
        $ctx = ['o' => new VisibilityDummy()];
        $this->assertSame('magic', $this->eval('o.magicProp', $ctx));
        $this->assertSame('called:x', $this->eval('o.magicCall("x")', $ctx));
    }

    #[Test]
    public function arrayAccessObjectsWork(): void
    {
        $ctx = ['ao' => new \ArrayObject(['k' => 'v'])];
        $this->assertSame('v', $this->eval('ao.k', $ctx));
        $this->assertNull($this->eval('ao.missing', $ctx));
    }

    #[Test]
    public function memberExistsCountsPublicOnly(): void
    {
        $o = new VisibilityStrict();
        $this->assertTrue(Operators::memberExists($o, 'name'));
        $this->assertTrue(Operators::memberExists($o, 'shout'));
        $this->assertFalse(Operators::memberExists($o, 'secret'));
        $this->assertFalse(Operators::memberExists($o, 'hidden'));
        $this->assertFalse(Operators::memberExists($o, 'nothing'));
    }

    // ---- calls --------------------------------------------------------------

    #[Test]
    public function closureValuesAreCallable(): void
    {
        $ctx = ['fn' => static fn (int $a): int => $a * 2, 'o' => ['cb' => static fn (): string => 'cb!']];
        $this->assertSame(6, $this->eval('fn(3)', $ctx));
        $this->assertSame('cb!', $this->eval('o.cb()', $ctx));
    }

    #[Test]
    public function arrayCallablePairWorks(): void
    {
        $ctx = ['pair' => [new EvalDummyClass(), 'greet']];
        $this->assertSame('hi', $this->eval('pair()', $ctx));
    }

    #[Test]
    public function stringsAreNeverCallables(): void
    {
        // 'strval' looks callable to is_callable but must not be invoked —
        // the error must name it as not-a-function, not invoke it
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/not.*function|function/');
        $this->eval('s("x")', ['s' => 'strval']);
    }

    // ---- no JS globals or shims ----------------------------------------------

    #[Test]
    public function noJsGlobals(): void
    {
        // Missing identifiers evaluate to null; member calls on null
        // evaluate to null — Math/JSON/parseInt/encodeURI do not exist.
        $this->assertNull($this->eval('Math'));
        $this->assertNull($this->eval('Math.round(1.5)'));
        $this->assertNull($this->eval('JSON.stringify({x: 1})'));
        $this->assertNull($this->eval('parseInt("5")'));
        $this->assertNull($this->eval('encodeURI("a b")'));
        $this->assertNull($this->eval('Object.keys({x: 1})'));
        $this->assertNull($this->eval('Array.isArray([1])'));
    }

    #[Test]
    public function methodCallsOnScalarsThrow(): void
    {
        // scalars and arrays have no methods — the error points at converters
        foreach (['s.toUpperCase()', 'n.toFixed(2)', 's.includes("e")'] as $expr) {
            try {
                $this->eval($expr, ['s' => 'hello', 'n' => 5, 'a' => [1]]);
                $this->fail("$expr should throw");
            } catch (RuntimeException $ex) {
                $this->assertStringContainsString('converter', $ex->getMessage());
            }
        }
    }

    #[Test]
    public function methodCallsOnArraysThrow(): void
    {
        try {
            $this->eval('a.map(x => x)', ['a' => [1]]);
            $this->fail('expected RuntimeException');
        } catch (RuntimeException $ex) {
            $this->assertStringContainsString('array', $ex->getMessage());
            $this->assertStringContainsString('| map', $ex->getMessage());
        }
    }

    #[Test]
    public function lengthMemberThrowsWithCountHint(): void
    {
        foreach (['s.length' => ['s' => 'x'], 'a.length' => ['a' => [1]]] as $expr => $ctx) {
            try {
                $this->eval($expr, $ctx);
                $this->fail("$expr should throw");
            } catch (RuntimeException $ex) {
                $this->assertStringContainsString('| count', $ex->getMessage());
            }
        }
    }

    #[Test]
    public function closureKeyedArrayCallsStillWork(): void
    {
        // arrays do have members — a Closure-valued key is callable
        $this->assertSame('cb', $this->eval('a.cb()', ['a' => ['cb' => static fn (): string => 'cb']]));
    }

    #[Test]
    public function missingMemberReadsStayForgiving(): void
    {
        $ctx = ['s' => 'hello', 'a' => [1], 'n' => 5];
        $this->assertNull($this->eval('s.missing', $ctx));
        $this->assertNull($this->eval('a.missing', $ctx));
        $this->assertNull($this->eval('n.missing', $ctx));
        $this->assertNull($this->eval('missing.anything.deep', $ctx));
    }

    #[Test]
    public function arrowFunctionsStillWork(): void
    {
        $this->assertSame(4, $this->eval('(x => x * 2)(2)'));
        $this->assertSame(7, $this->eval('((a, b) => a + b)(3, 4)'));
    }
}

enum PhpSemanticsBacked: string
{
    case Ok = 'ok';
    case Bad = 'bad';
}

enum PhpSemanticsUnit
{
    case Ready;
    case Done;
}

class EvalDummyClass
{
    public function greet(): string
    {
        return 'hi';
    }
}

class VisibilityStrict
{
    public string $name = 'pub';
    public readonly string $readonlyProp;
    private string $secret = 'hidden-prop';

    public function __construct()
    {
        $this->readonlyProp = 'ro';
    }

    public function shout(): string
    {
        return 'shout!';
    }

    public static function greetStatic(): string
    {
        return 'hi-static';
    }

    private function hidden(): string
    {
        return 'hidden-method';
    }
}

class VisibilityDummy
{
    public string $name = 'pub';

    public function __get(string $name): mixed
    {
        return $name === 'magicProp' ? 'magic' : null;
    }

    public function __call(string $name, array $args): mixed
    {
        return $name === 'magicCall' ? 'called:' . ($args[0] ?? '') : null;
    }
}
