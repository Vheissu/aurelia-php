<?php

declare(strict_types=1);

namespace Aurelia\Runtime\Tests;

use Aurelia\ExpressionParser\Ast\AccessKeyedExpression;
use Aurelia\ExpressionParser\Ast\AccessMemberExpression;
use Aurelia\ExpressionParser\Ast\AccessScopeExpression;
use Aurelia\ExpressionParser\Ast\AccessThisExpression;
use Aurelia\ExpressionParser\Ast\DestructuringAssignmentExpression;
use Aurelia\ExpressionParser\Ast\DestructuringAssignmentRestExpression;
use Aurelia\ExpressionParser\Ast\DestructuringAssignmentSingleExpression;
use Aurelia\ExpressionParser\Ast\PrimitiveLiteralExpression;
use Aurelia\ExpressionParser\AstKind;
use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\Runtime\Ast;
use Aurelia\Runtime\AstEvaluator;
use Aurelia\Runtime\RuntimeError;
use Aurelia\Runtime\RuntimeException;
use Aurelia\Runtime\Scope;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AstEvalTest extends TestCase
{
    private ExpressionParser $parser;

    protected function setUp(): void
    {
        $this->parser = new ExpressionParser();
    }

    private function eval(string $expr, Scope $scope, ExpressionType $type = ExpressionType::IsProperty): mixed
    {
        return Ast::evaluate($this->parser->parse($expr, $type), $scope);
    }

    private function scope(array|object $ctx, ?array $oc = null, bool $boundary = false): Scope
    {
        return Scope::create($ctx, $oc, $boundary);
    }

    // ---- scope lookups -----------------------------------------------------

    #[Test]
    public function accessScopeReadsBindingContext(): void
    {
        $scope = $this->scope(['a' => 42]);
        $this->assertSame(42, $this->eval('a', $scope));
    }

    #[Test]
    public function accessScopeReadsOverrideContextFirst(): void
    {
        $scope = $this->scope(['a' => 'binding'], ['a' => 'override']);
        $this->assertSame('override', $this->eval('a', $scope));
    }

    #[Test]
    public function missingScopePropertyYieldsNull(): void
    {
        $scope = $this->scope([]);
        $this->assertNull($this->eval('nope', $scope));
        $this->assertNull($this->eval('nope.nested.deep', $scope));
    }

    #[Test]
    public function parentWalkFindsOuterScope(): void
    {
        $root = ['shared' => 'root-val'];
        $parent = Scope::create($root);
        $inner = ['mine' => 1];
        $child = Scope::fromParent($parent, $inner);
        $this->assertSame('root-val', $this->eval('shared', $child));
        $this->assertSame(1, $this->eval('mine', $child));
    }

    #[Test]
    public function boundaryStopsWalk(): void
    {
        $root = ['shared' => 'root-val'];
        $parent = Scope::create($root);
        $midCtx = ['other' => 1];
        $mid = Scope::fromParent($parent, $midCtx);
        $innerCtx = [];
        $child = Scope::fromParent($mid, $innerCtx);
        $this->assertSame('root-val', $this->eval('shared', $child));

        // with a boundary scope in the middle, the root is unreachable
        $bc2 = ['b' => 2];
        $boundary = Scope::create($bc2, null, true);
        $innerCtx2 = [];
        $c2 = Scope::fromParent($boundary, $innerCtx2);
        $this->assertNull($this->eval('shared', $c2));
    }

    #[Test]
    public function parentKeywordSkipsToAncestor(): void
    {
        $root = ['x' => 'root'];
        $parent = Scope::create($root);
        $midCtx = ['x' => 'mid'];
        $mid = Scope::fromParent($parent, $midCtx);
        $childCtx = ['x' => 'child'];
        $child = Scope::fromParent($mid, $childCtx);
        $this->assertSame('child', $this->eval('x', $child));
        $this->assertSame('mid', $this->eval('$parent.x', $child));
        $this->assertSame('root', $this->eval('$parent.$parent.x', $child));
        $this->assertNull($this->eval('$parent.$parent.$parent.x', $child));
    }

    #[Test]
    public function thisRefersToBoundaryContext(): void
    {
        $root = ['x' => 'root'];
        $parent = Scope::create($root, null, true);
        $innerCtx = [];
        $child = Scope::fromParent($parent, $innerCtx);
        $this->assertSame('root', $this->eval('this.x', $child));
        $this->assertSame($root, $this->eval('this', $child));
    }

    #[Test]
    public function dollarThisIsCurrentContext(): void
    {
        $ctx = ['x' => 'here'];
        $scope = Scope::create($ctx);
        $this->assertSame($ctx, $this->eval('$this', $scope));
        $this->assertSame('here', $this->eval('$this.x', $scope));
    }

    #[Test]
    public function hostAccessWithoutHostThrows(): void
    {
        $scope = $this->scope(['a' => 1]);
        $this->expectException(RuntimeException::class);
        $this->eval('$host', $scope);
    }

    // ---- member / keyed ------------------------------------------------------

    #[Test]
    public function memberAccessOnAssoc(): void
    {
        $scope = $this->scope(['o' => ['deep' => 'v']]);
        $this->assertSame('v', $this->eval('o.deep', $scope));
    }

    #[Test]
    public function memberAccessOnObject(): void
    {
        $obj = new \stdClass();
        $obj->prop = 'p';
        $scope = $this->scope(['o' => $obj]);
        $this->assertSame('p', $this->eval('o.prop', $scope));
    }

    #[Test]
    public function memberAccessOnMissingIntermediateIsNull(): void
    {
        $scope = $this->scope(['a' => 1]);
        $this->assertNull($this->eval('a.b.c', $scope));
    }

    #[Test]
    public function keyedAccess(): void
    {
        $scope = $this->scope(['arr' => [10, 20], 'i' => 1, 'o' => ['k' => 'v']]);
        $this->assertSame(20, $this->eval('arr[i]', $scope));
        $this->assertSame('v', $this->eval('o["k"]', $scope));
    }

    #[Test]
    public function optionalChainingShortCircuits(): void
    {
        $scope = $this->scope(['a' => null]);
        $this->assertNull($this->eval('a?.b?.c', $scope));
        $this->assertNull($this->eval('a?.b', $scope));
        $this->assertNull($this->eval('a?.[0]', $scope));
    }

    #[Test]
    public function optionalChainingOnPresent(): void
    {
        $scope = $this->scope(['a' => ['b' => ['c' => 5]]]);
        $this->assertSame(5, $this->eval('a?.b?.c', $scope));
    }

    // ---- calls ---------------------------------------------------------------

    #[Test]
    public function scopeCallInvokesContextMethod(): void
    {
        $vm = new class {
            public function greet(string $n): string
            {
                return "hi $n";
            }
        };
        $scope = $this->scope($vm);
        $this->assertSame('hi bob', $this->eval('greet("bob")', $scope));
    }

    #[Test]
    public function scopeCallOnArrayClosure(): void
    {
        $scope = $this->scope(['fn' => fn (int $x) => $x * 2]);
        $this->assertSame(6, $this->eval('fn(3)', $scope));
    }

    #[Test]
    public function missingCallYieldsNullNonStrict(): void
    {
        $scope = $this->scope([]);
        $this->assertNull($this->eval('nope()', $scope));
        $this->assertNull($this->eval('a.b.c()', $scope));
    }

    #[Test]
    public function nonFunctionCallThrows(): void
    {
        $scope = $this->scope(['x' => 42]);
        $this->expectException(RuntimeException::class);
        $this->eval('x()', $scope);
    }

    #[Test]
    public function optionalCallOnMissingIsNull(): void
    {
        $scope = $this->scope(['o' => new \stdClass()]);
        $this->assertNull($this->eval('o?.missing()', $scope));
        $this->assertNull($this->eval('missing?.fn()', $scope));
    }

    #[Test]
    public function memberAccessOnStringIsNull(): void
    {
        $scope = $this->scope(['s' => 'hello']);
        $this->assertNull($this->eval('s.toUpperCase', $scope));
    }

    #[Test]
    public function memberCallOnStringThrowsConverterHint(): void
    {
        $scope = $this->scope(['s' => 'hello']);
        $this->expectException(\Aurelia\Runtime\RuntimeException::class);
        $this->expectExceptionMessageMatches('/converter/');
        $this->eval('s.toUpperCase()', $scope);
    }

    #[Test]
    public function keyedCall(): void
    {
        $scope = $this->scope(['o' => ['cb' => fn (int $x) => $x + 1], 'k' => 'cb']);
        $this->assertSame(3, $this->eval('o[k](2)', $scope));
    }

    // ---- literals -------------------------------------------------------------

    #[Test]
    public function arrayLiteral(): void
    {
        $scope = $this->scope(['x' => 5]);
        $this->assertSame([1, 5, 'a'], $this->eval('[1, x, "a"]', $scope));
    }

    #[Test]
    public function sparseArrayLiteral(): void
    {
        $scope = $this->scope([]);
        $this->assertSame([null, 1], $this->eval('[, 1]', $scope));
    }

    #[Test]
    public function objectLiteral(): void
    {
        $scope = $this->scope(['x' => 5]);
        $this->assertSame(['a' => 1, 'b' => 5], $this->eval('{a: 1, b: x}', $scope));
    }

    // ---- templates --------------------------------------------------------------

    #[Test]
    public function templateConcatenates(): void
    {
        $scope = $this->scope(['n' => 'world', 'x' => 3]);
        $this->assertSame('hi world 3!', $this->eval('`hi ${n} ${x}!`', $scope));
    }

    #[Test]
    public function taggedTemplate(): void
    {
        $scope = $this->scope(['tag' => fn (array $strings, mixed $v) => $strings[0] . strtoupper($v) . $strings[1]]);
        $this->assertSame('aXb', $this->eval('tag`a${"x"}b`', $scope));
    }

    #[Test]
    public function interpolationExpression(): void
    {
        $scope = $this->scope(['name' => 'Fred', 'age' => 30]);
        $this->assertSame('Fred is 30', $this->eval('${name} is ${age}', $scope, ExpressionType::Interpolation));
    }

    // ---- unary / conditional ----------------------------------------------------

    #[Test]
    public function unaryOperators(): void
    {
        $scope = $this->scope(['n' => 5, 's' => 'x', 'l' => [1]]);
        $this->assertSame(-5, $this->eval('-n', $scope));
        $this->assertSame(5, $this->eval('+n', $scope));
        $this->assertFalse($this->eval('!n', $scope));
        $this->assertSame('int', $this->eval('typeof n', $scope));
        $this->assertSame('string', $this->eval('typeof s', $scope));
        $this->assertSame('array', $this->eval('typeof l', $scope));
    }

    #[Test]
    public function voidIsAParseError(): void
    {
        $this->expectException(\Aurelia\ExpressionParser\ParserException::class);
        $this->expectExceptionMessageMatches('/void/');
        $this->parser->parse('void n');
    }

    #[Test]
    public function newIsAParseError(): void
    {
        $this->expectException(\Aurelia\ExpressionParser\ParserException::class);
        $this->expectExceptionMessageMatches('/new/');
        $this->parser->parse('new Date()');
    }

    #[Test]
    public function incrementDecrement(): void
    {
        $ctx = ['n' => 5];
        $scope = Scope::create($ctx);
        $this->assertSame(5, $this->eval('n++', $scope)); // postfix returns old
        $this->assertSame(6, $ctx['n']);
        $this->assertSame(7, $this->eval('++n', $scope)); // prefix returns new
        $this->assertSame(7, $ctx['n']);
        $this->assertSame(7, $this->eval('n--', $scope));
        $this->assertSame(6, $ctx['n']);
    }

    #[Test]
    public function conditional(): void
    {
        $scope = $this->scope(['t' => true, 'f' => false]);
        $this->assertSame('y', $this->eval('t ? "y" : "n"', $scope));
        $this->assertSame('n', $this->eval('f ? "y" : "n"', $scope));
    }

    // ---- arrow functions --------------------------------------------------------

    #[Test]
    public function arrowFunctionEvaluatesToClosure(): void
    {
        $scope = $this->scope(['base' => 10]);
        $fn = $this->eval('(x) => x + base', $scope);
        $this->assertInstanceOf(\Closure::class, $fn);
        $this->assertSame(15, $fn(5));
    }

    #[Test]
    public function arrowRestParams(): void
    {
        $scope = $this->scope([]);
        $fn = $this->eval('(a, ...rest) => rest[1]', $scope);
        $this->assertSame(3, $fn(1, 2, 3));
    }

    // ---- assignments --------------------------------------------------------------

    #[Test]
    public function assignToScopeWritesBindingContext(): void
    {
        $ctx = ['a' => 1];
        $scope = Scope::create($ctx);
        Ast::assign($this->parser->parse('a'), $scope, null, null, 99);
        $this->assertSame(99, $ctx['a']);
    }

    #[Test]
    public function assignMemberOnObject(): void
    {
        $obj = new \stdClass();
        $scope = $this->scope(['o' => $obj]);
        Ast::assign($this->parser->parse('o.x'), $scope, null, null, 'v');
        $this->assertSame('v', $obj->x);
    }

    #[Test]
    public function assignMemberOnAssocContext(): void
    {
        $ctx = ['o' => ['k' => 'old']];
        $scope = Scope::create($ctx);
        Ast::assign($this->parser->parse('o.k'), $scope, null, null, 'new');
        $this->assertSame('new', $ctx['o']['k']);
    }

    #[Test]
    public function assignKeyedWritesSparseIndex(): void
    {
        $ctx = ['arr' => [1, 2]];
        $scope = Scope::create($ctx);
        Ast::assign($this->parser->parse('arr[4]'), $scope, null, null, 'x');
        $this->assertSame([1, 2, 4 => 'x'], $ctx['arr']);
    }

    #[Test]
    public function assignKeyedWritesLiteralKeys(): void
    {
        $ctx = ['arr' => [1, 2, 3]];
        $scope = Scope::create($ctx);
        Ast::assign($this->parser->parse('arr["length"]'), $scope, null, null, 1);
        $this->assertSame([1, 2, 3, 'length' => 1], $ctx['arr']);
    }

    #[Test]
    public function compoundAssignments(): void
    {
        $ctx = ['a' => 10, 's' => 'x'];
        $scope = Scope::create($ctx);
        $this->eval('a += 5', $scope);
        $this->assertSame(15, $ctx['a']);
        $this->eval('a -= 5', $scope);
        $this->assertSame(10, $ctx['a']);
        $this->eval('a *= 3', $scope);
        $this->assertSame(30, $ctx['a']);
        $this->eval('a /= 3', $scope);
        $this->assertEquals(10, $ctx['a']); // fdiv produces a float
        $this->eval('s += "y"', $scope);
        $this->assertSame('xy', $ctx['s']);
    }

    #[Test]
    public function assignToHostThrows(): void
    {
        $scope = $this->scope([]);
        $this->expectException(RuntimeException::class);
        Ast::assign($this->parser->parse('$host'), $scope, null, null, 1);
    }

    // ---- destructuring ------------------------------------------------------------

    private function accessScopeMember(string $name): AccessMemberExpression
    {
        return new AccessMemberExpression(false, new AccessThisExpression(0), $name);
    }

    private function accessKeyed(int $index): AccessKeyedExpression
    {
        return new AccessKeyedExpression(false, new AccessThisExpression(0), new PrimitiveLiteralExpression($index));
    }

    #[Test]
    public function destructuringAssignList(): void
    {
        // [a, b] = [1, 2] built programmatically (as in TS ast.spec)
        $bc = [];
        $ast = new DestructuringAssignmentExpression(
            AstKind::ArrayDestructuring,
            [
                new DestructuringAssignmentSingleExpression($this->accessScopeMember('a'), $this->accessKeyed(0), null),
                new DestructuringAssignmentSingleExpression($this->accessScopeMember('b'), $this->accessKeyed(1), null),
            ],
            null,
            null,
        );
        Ast::assign($ast, Scope::create($bc), null, null, [1, 2]);
        $this->assertSame(['a' => 1, 'b' => 2], $bc);
    }

    #[Test]
    public function destructuringAssignRest(): void
    {
        $bc = [];
        $ast = new DestructuringAssignmentExpression(
            AstKind::ArrayDestructuring,
            [
                new DestructuringAssignmentRestExpression($this->accessScopeMember('rest'), 1),
            ],
            null,
            null,
        );
        Ast::assign($ast, Scope::create($bc), null, null, [1, 2, 3]);
        $this->assertSame(['rest' => [2, 3]], $bc);
    }

    #[Test]
    public function destructuringNullSourceIsIgnored(): void
    {
        $bc = ['a' => 'keep'];
        $ast = new DestructuringAssignmentExpression(
            AstKind::ArrayDestructuring,
            [
                new DestructuringAssignmentSingleExpression($this->accessScopeMember('a'), $this->accessKeyed(0), null),
            ],
            null,
            null,
        );
        Ast::assign($ast, Scope::create($bc), null, null, null);
        $this->assertSame(['a' => 'keep'], $bc);
    }

    #[Test]
    public function destructuringNonObjectThrows(): void
    {
        $bc = [];
        $ast = new DestructuringAssignmentExpression(
            AstKind::ArrayDestructuring,
            [
                new DestructuringAssignmentSingleExpression($this->accessScopeMember('a'), $this->accessKeyed(0), null),
            ],
            null,
            null,
        );
        try {
            Ast::assign($ast, Scope::create($bc), null, null, 42);
            $this->fail('expected');
        } catch (RuntimeException $e) {
            $this->assertSame(RuntimeError::AstDestructNull, $e->errorCode);
        }
    }

    // ---- strict mode ------------------------------------------------------------

    #[Test]
    public function strictModeThrowsOnMissingMember(): void
    {
        $e = new AstEvaluator();
        $e->strict = true;
        $scope = $this->scope(['a' => null]);
        $this->expectException(RuntimeException::class);
        Ast::evaluate($this->parser->parse('a.b'), $scope, $e);
    }

    #[Test]
    public function strictModeAllowsOptionalChain(): void
    {
        $e = new AstEvaluator();
        $e->strict = true;
        $scope = $this->scope(['a' => null]);
        $this->assertNull(Ast::evaluate($this->parser->parse('a?.b'), $scope, $e));
    }
}
