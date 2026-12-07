<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser\Tests;

use Aurelia\ExpressionParser\Ast\AccessBoundaryExpression;
use Aurelia\ExpressionParser\Ast\AccessKeyedExpression;
use Aurelia\ExpressionParser\Ast\AccessMemberExpression;
use Aurelia\ExpressionParser\Ast\AccessScopeExpression;
use Aurelia\ExpressionParser\Ast\AccessThisExpression;
use Aurelia\ExpressionParser\Ast\ArrayBindingPattern;
use Aurelia\ExpressionParser\Ast\ArrayLiteralExpression;
use Aurelia\ExpressionParser\Ast\ArrowFunction;
use Aurelia\ExpressionParser\Ast\AssignExpression;
use Aurelia\ExpressionParser\Ast\BinaryExpression;
use Aurelia\ExpressionParser\Ast\BindingBehaviorExpression;
use Aurelia\ExpressionParser\Ast\BindingIdentifier;
use Aurelia\ExpressionParser\Ast\CallFunctionExpression;
use Aurelia\ExpressionParser\Ast\CallMemberExpression;
use Aurelia\ExpressionParser\Ast\CallScopeExpression;
use Aurelia\ExpressionParser\Ast\ConditionalExpression;
use Aurelia\ExpressionParser\Ast\CustomExpression;
use Aurelia\ExpressionParser\Ast\DestructuringAssignmentExpression;
use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\Ast\ForOfStatement;
use Aurelia\ExpressionParser\Ast\Interpolation;
use Aurelia\ExpressionParser\Ast\ObjectBindingPattern;
use Aurelia\ExpressionParser\Ast\ObjectLiteralExpression;
use Aurelia\ExpressionParser\Ast\PrimitiveLiteralExpression;
use Aurelia\ExpressionParser\Ast\TaggedTemplateExpression;
use Aurelia\ExpressionParser\Ast\TemplateExpression;
use Aurelia\ExpressionParser\Ast\UnaryExpression;
use Aurelia\ExpressionParser\Ast\ValueConverterExpression;
use Aurelia\ExpressionParser\AstKind;
use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\ExpressionParser\ParseError;
use Aurelia\ExpressionParser\ParserException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ExpressionParserTest extends TestCase
{
    private ExpressionParser $parser;

    protected function setUp(): void
    {
        $this->parser = new ExpressionParser();
    }

    private function parse(string $expr, ExpressionType $type = ExpressionType::IsProperty): ?Expression
    {
        return $this->parser->parse($expr, $type);
    }

    // ---- primitives -------------------------------------------------------

    #[Test]
    public function parsesStringLiteral(): void
    {
        $ast = $this->parse("'foo'");
        $this->assertInstanceOf(PrimitiveLiteralExpression::class, $ast);
        $this->assertSame('foo', $ast->value);
    }

    #[Test]
    public function parsesNumericLiterals(): void
    {
        $this->assertSame(42, $this->parse('42')->value);
        $this->assertSame(4.2, $this->parse('4.2')->value);
        $this->assertSame(0.5, $this->parse('.5')->value);
        $this->assertSame(42, $this->parse('42.')->value);
    }

    #[Test]
    public function parsesKeywordsAsSharedLiterals(): void
    {
        $this->assertTrue($this->parse('true')->value);
        $this->assertFalse($this->parse('false')->value);
        $this->assertNull($this->parse('null')->value);
        $this->assertNull($this->parse('undefined')->value);
    }

    #[Test]
    public function parsesThisAndThisScope(): void
    {
        $this->assertInstanceOf(AccessBoundaryExpression::class, $this->parse('this'));
        $this->assertSame(0, $this->parse('$this')->ancestor);
    }

    #[Test]
    public function parsesParentChain(): void
    {
        $ast = $this->parse('$parent.$parent.$parent');
        $this->assertInstanceOf(AccessThisExpression::class, $ast);
        $this->assertSame(3, $ast->ancestor);
    }

    #[Test]
    public function parsesSimpleScopeAccess(): void
    {
        $ast = $this->parse('foo');
        $this->assertInstanceOf(AccessScopeExpression::class, $ast);
        $this->assertSame('foo', $ast->name);
        $this->assertSame(0, $ast->ancestor);
    }

    #[Test]
    public function parsesParentScopedAccess(): void
    {
        $ast = $this->parse('$parent.foo');
        $this->assertInstanceOf(AccessScopeExpression::class, $ast);
        $this->assertSame(1, $ast->ancestor);
    }

    #[Test]
    public function parsesThisMemberAccessAsScope(): void
    {
        $ast = $this->parse('$this.foo');
        $this->assertInstanceOf(AccessScopeExpression::class, $ast);
        $this->assertSame(0, $ast->ancestor);
    }

    // ---- member / keyed access -------------------------------------------

    #[Test]
    public function parsesMemberAccess(): void
    {
        $ast = $this->parse('foo.bar');
        $this->assertInstanceOf(AccessMemberExpression::class, $ast);
        $this->assertSame('bar', $ast->name);
        $this->assertInstanceOf(AccessScopeExpression::class, $ast->object);
    }

    #[Test]
    public function parsesKeyedAccess(): void
    {
        $ast = $this->parse('foo[bar]');
        $this->assertInstanceOf(AccessKeyedExpression::class, $ast);
        $this->assertInstanceOf(AccessScopeExpression::class, $ast->key);
    }

    #[Test]
    public function parsesOptionalMemberAccess(): void
    {
        $ast = $this->parse('foo?.bar');
        $this->assertInstanceOf(AccessMemberExpression::class, $ast);
        $this->assertTrue($ast->optional);
    }

    #[Test]
    public function parsesOptionalKeyedAccess(): void
    {
        $ast = $this->parse('foo?.[bar]');
        $this->assertInstanceOf(AccessKeyedExpression::class, $ast);
        $this->assertTrue($ast->optional);
    }

    #[Test]
    public function parsesThisMemberChain(): void
    {
        $ast = $this->parse('this.a.b');
        $this->assertInstanceOf(AccessMemberExpression::class, $ast);
        $this->assertSame('b', $ast->name);
        $this->assertInstanceOf(AccessMemberExpression::class, $ast->object);
        $this->assertInstanceOf(AccessBoundaryExpression::class, $ast->object->object);
    }

    // ---- calls ------------------------------------------------------------

    #[Test]
    public function parsesScopeCall(): void
    {
        $ast = $this->parse('fn(1, 2)');
        $this->assertInstanceOf(CallScopeExpression::class, $ast);
        $this->assertSame('fn', $ast->name);
        $this->assertCount(2, $ast->args);
    }

    #[Test]
    public function parsesMemberCall(): void
    {
        $ast = $this->parse('foo.bar(1)');
        $this->assertInstanceOf(CallMemberExpression::class, $ast);
        $this->assertSame('bar', $ast->name);
        $this->assertFalse($ast->optionalMember);
        $this->assertFalse($ast->optionalCall);
    }

    #[Test]
    public function parsesOptionalCall(): void
    {
        $ast = $this->parse('foo?.bar?.(1)');
        $this->assertInstanceOf(CallMemberExpression::class, $ast);
        $this->assertTrue($ast->optionalMember);
        $this->assertTrue($ast->optionalCall);
    }

    #[Test]
    public function formerJsGlobalsParseAsOrdinaryScopeAccess(): void
    {
        $ast = $this->parse('Math.round(x)');
        $this->assertInstanceOf(\Aurelia\ExpressionParser\Ast\CallMemberExpression::class, $ast);
        $ast = $this->parse('parseInt');
        $this->assertInstanceOf(AccessScopeExpression::class, $ast);
    }

    // ---- operators --------------------------------------------------------

    #[Test]
    public function parsesUnaryExpressions(): void
    {
        foreach (['!', '-', '+', 'typeof'] as $op) {
            $ast = $this->parse("$op x");
            $this->assertInstanceOf(UnaryExpression::class, $ast);
            $this->assertSame($op, $ast->operation);
            $this->assertSame(0, $ast->pos);
        }
        $ast = $this->parse('x--');
        $this->assertSame(1, $ast->pos);
        $ast = $this->parse('--x');
        $this->assertSame(0, $ast->pos);
        $ast = $this->parse('x++');
        $this->assertSame(1, $ast->pos);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function binaryOps(): iterable
    {
        foreach (['+', '-', '*', '/', '%', '**', '<', '>', '<=', '>=', 'in', 'instanceof', '==', '!=', '===', '!==', '&&', '||', '??'] as $op) {
            yield $op => [$op];
        }
    }

    #[DataProvider('binaryOps')]
    #[Test]
    public function parsesBinaryOperators(string $op): void
    {
        $ast = $this->parse("a $op b");
        $this->assertInstanceOf(BinaryExpression::class, $ast);
        $this->assertSame($op, $ast->operation);
    }

    #[Test]
    public function binaryPrecedenceIsRespected(): void
    {
        // a + b * c parses as a + (b * c)
        $ast = $this->parse('a + b * c');
        $this->assertSame('+', $ast->operation);
        $this->assertInstanceOf(BinaryExpression::class, $ast->right);
        $this->assertSame('*', $ast->right->operation);
    }

    #[Test]
    public function parsesConditional(): void
    {
        $ast = $this->parse('a ? b : c');
        $this->assertInstanceOf(ConditionalExpression::class, $ast);
        $this->assertSame('b', $ast->yes->name);
        $this->assertSame('c', $ast->no->name);
    }

    #[Test]
    public function parsesAssignments(): void
    {
        foreach (['=', '/=', '*=', '+=', '-='] as $op) {
            $ast = $this->parse("a $op b");
            $this->assertInstanceOf(AssignExpression::class, $ast);
            $this->assertSame($op, $ast->op);
        }
    }

    #[Test]
    public function rejectsDestructuringAssignmentSyntax(): void
    {
        // matches TS: [a, b] = arr is not valid expression syntax; destructuring
        // only exists in for-of declarations or hand-built ASTs
        $this->expectParseError('[a, b] = arr', ParseError::LhsNotAssignable);
    }

    // ---- literals ---------------------------------------------------------

    #[Test]
    public function parsesArrayLiteral(): void
    {
        $ast = $this->parse('[1, "a", x]');
        $this->assertInstanceOf(ArrayLiteralExpression::class, $ast);
        $this->assertCount(3, $ast->elements);
    }

    #[Test]
    public function parsesSparseArrayLiteral(): void
    {
        $ast = $this->parse('[,1,,]');
        $this->assertInstanceOf(ArrayLiteralExpression::class, $ast);
        $this->assertCount(3, $ast->elements);
        $this->assertNull($ast->elements[0]->value);
        $this->assertNull($ast->elements[2]->value);
    }

    #[Test]
    public function parsesObjectLiteral(): void
    {
        $ast = $this->parse('{a: 1, "b": x, c}');
        $this->assertInstanceOf(ObjectLiteralExpression::class, $ast);
        $this->assertSame(['a', 'b', 'c'], $ast->keys);
        $this->assertCount(3, $ast->values);
    }

    #[Test]
    public function parsesParenthesized(): void
    {
        $ast = $this->parse('(a + b) * c');
        $this->assertSame('*', $ast->operation);
        $this->assertInstanceOf(BinaryExpression::class, $ast->left);
        $this->assertSame('+', $ast->left->operation);
    }

    // ---- arrow functions --------------------------------------------------

    #[Test]
    public function parsesSingleParamArrow(): void
    {
        $ast = $this->parse('a => a + 1');
        $this->assertInstanceOf(ArrowFunction::class, $ast);
        $this->assertCount(1, $ast->args);
        $this->assertSame('a', $ast->args[0]->name);
        $this->assertFalse($ast->rest);
    }

    #[Test]
    public function parsesParenArrow(): void
    {
        $ast = $this->parse('(a, b) => a * b');
        $this->assertInstanceOf(ArrowFunction::class, $ast);
        $this->assertSame(['a', 'b'], array_map(fn ($p) => $p->name, $ast->args));
    }

    #[Test]
    public function parsesRestArrow(): void
    {
        $ast = $this->parse('(...args) => args.length');
        $this->assertInstanceOf(ArrowFunction::class, $ast);
        $this->assertTrue($ast->rest);
        $this->assertSame('args', $ast->args[0]->name);
    }

    #[Test]
    public function parsesZeroParamArrow(): void
    {
        $ast = $this->parse('() => 42');
        $this->assertInstanceOf(ArrowFunction::class, $ast);
        $this->assertCount(0, $ast->args);
    }

    #[Test]
    public function rejectsArrowFunctionBody(): void
    {
        $this->expectParseError('(a) => { return a; }', ParseError::NoArrowFnBody);
    }

    #[Test]
    public function rejectsArrowDefaultParams(): void
    {
        $this->expectParseError('(a = 1) => a', ParseError::NoArrowParamDefaultValue);
    }

    #[Test]
    public function rejectsRestNotLast(): void
    {
        $this->expectParseError('(...a, b) => a', ParseError::RestMustBeLast);
    }

    // ---- templates --------------------------------------------------------

    #[Test]
    public function parsesTemplateTail(): void
    {
        $ast = $this->parse('`foo`');
        $this->assertInstanceOf(TemplateExpression::class, $ast);
        $this->assertSame(['foo'], $ast->cooked);
        $this->assertSame([], $ast->expressions);
    }

    #[Test]
    public function parsesTemplateWithExpressions(): void
    {
        $ast = $this->parse('`a${b}c${d}e`');
        $this->assertInstanceOf(TemplateExpression::class, $ast);
        $this->assertSame(['a', 'c', 'e'], $ast->cooked);
        $this->assertCount(2, $ast->expressions);
    }

    #[Test]
    public function parsesTaggedTemplate(): void
    {
        $ast = $this->parse('foo`a${b}c`');
        $this->assertInstanceOf(TaggedTemplateExpression::class, $ast);
        $this->assertSame(['a', 'c'], $ast->cooked);
        $this->assertCount(1, $ast->expressions);
    }

    // ---- value converters / binding behaviors ------------------------------

    #[Test]
    public function parsesValueConverter(): void
    {
        $ast = $this->parse('a | vc');
        $this->assertInstanceOf(ValueConverterExpression::class, $ast);
        $this->assertSame('vc', $ast->name);
    }

    #[Test]
    public function parsesValueConverterWithArgs(): void
    {
        $ast = $this->parse('a | vc:1:x');
        $this->assertCount(2, $ast->args);
    }

    #[Test]
    public function parsesChainedValueConverters(): void
    {
        $ast = $this->parse('a | vc1 | vc2');
        $this->assertSame('vc2', $ast->name);
        $this->assertInstanceOf(ValueConverterExpression::class, $ast->expression);
        $this->assertSame('vc1', $ast->expression->name);
    }

    #[Test]
    public function parsesBindingBehavior(): void
    {
        $ast = $this->parse('a & bb');
        $this->assertInstanceOf(BindingBehaviorExpression::class, $ast);
        $this->assertSame('bb', $ast->name);
    }

    #[Test]
    public function parsesBindingBehaviorWithArgsAndConverter(): void
    {
        $ast = $this->parse('a | vc & bb:x');
        $this->assertInstanceOf(BindingBehaviorExpression::class, $ast);
        $this->assertCount(1, $ast->args);
        $this->assertInstanceOf(ValueConverterExpression::class, $ast->expression);
    }

    // ---- for-of ------------------------------------------------------------

    #[Test]
    public function parsesForOf(): void
    {
        $ast = $this->parse('item of items', ExpressionType::IsIterator);
        $this->assertInstanceOf(ForOfStatement::class, $ast);
        $this->assertInstanceOf(BindingIdentifier::class, $ast->declaration);
        $this->assertSame('item', $ast->declaration->name);
        $this->assertInstanceOf(AccessScopeExpression::class, $ast->iterable);
        $this->assertSame(-1, $ast->semiIdx);
    }

    #[Test]
    public function parsesForOfWithKeyOption(): void
    {
        $ast = $this->parse('item of items; key: id', ExpressionType::IsIterator);
        $this->assertInstanceOf(ForOfStatement::class, $ast);
        $this->assertSame(13, $ast->semiIdx);
    }

    #[Test]
    public function parsesForOfWithObjectDestructuring(): void
    {
        $ast = $this->parse('{a, b: c} of items', ExpressionType::IsIterator);
        $this->assertInstanceOf(ForOfStatement::class, $ast);
        $this->assertInstanceOf(ObjectBindingPattern::class, $ast->declaration);
    }

    #[Test]
    public function parsesForOfWithArrayDestructuring(): void
    {
        $ast = $this->parse('[a, b] of items', ExpressionType::IsIterator);
        $this->assertInstanceOf(ForOfStatement::class, $ast);
        $this->assertInstanceOf(DestructuringAssignmentExpression::class, $ast->declaration);
        $this->assertSame(AstKind::ArrayDestructuring, $ast->declaration->kind);
        $this->assertCount(2, $ast->declaration->list);
    }

    #[Test]
    public function rejectsInvalidForOfDeclaration(): void
    {
        $this->expectParseError('a.b of items', ParseError::InvalidIdentifierInForOf, ExpressionType::IsIterator);
    }

    #[Test]
    public function rejectsForOfWithoutOf(): void
    {
        $this->expectParseError('a in items', ParseError::InvalidIdentifierInForOf, ExpressionType::IsIterator);
    }

    // ---- interpolation -----------------------------------------------------

    #[Test]
    public function parsesInterpolation(): void
    {
        $ast = $this->parse('Hello ${name}!', ExpressionType::Interpolation);
        $this->assertInstanceOf(Interpolation::class, $ast);
        $this->assertSame(['Hello ', '!'], $ast->parts);
        $this->assertCount(1, $ast->expressions);
        $this->assertFalse($ast->isMulti);
    }

    #[Test]
    public function parsesMultiPartInterpolation(): void
    {
        $ast = $this->parse('${a}-${b}', ExpressionType::Interpolation);
        $this->assertInstanceOf(Interpolation::class, $ast);
        $this->assertTrue($ast->isMulti);
    }

    #[Test]
    public function returnsNullInterpolationWithoutMarkers(): void
    {
        $this->assertNull($this->parse('plain text', ExpressionType::Interpolation));
    }

    // ---- custom ------------------------------------------------------------

    #[Test]
    public function parsesCustomExpression(): void
    {
        $ast = $this->parse('anything goes here', ExpressionType::IsCustom);
        $this->assertInstanceOf(CustomExpression::class, $ast);
        $this->assertSame('anything goes here', $ast->value);
    }

    // ---- removed keywords --------------------------------------------------

    #[Test]
    public function newIsAParseError(): void
    {
        $this->expectException(\Aurelia\ExpressionParser\ParserException::class);
        $this->expectExceptionMessageMatches('/"new" is not supported/');
        $this->parse('new Foo(1, 2)');
    }

    #[Test]
    public function voidIsAParseError(): void
    {
        $this->expectException(\Aurelia\ExpressionParser\ParserException::class);
        $this->expectExceptionMessageMatches('/"void" is not supported/');
        $this->parse('void x');
    }

    #[Test]
    public function parsesElvisExpression(): void
    {
        $ast = $this->parse('a ?: b');
        $this->assertInstanceOf(\Aurelia\ExpressionParser\Ast\ElvisExpression::class, $ast);
        $ast = $this->parse('a ? b : c');
        $this->assertInstanceOf(\Aurelia\ExpressionParser\Ast\ConditionalExpression::class, $ast);
        // Elvis binds looser than ?: branches
        $ast = $this->parse('a ?: b ?: c');
        $this->assertInstanceOf(\Aurelia\ExpressionParser\Ast\ElvisExpression::class, $ast);
        $this->assertInstanceOf(\Aurelia\ExpressionParser\Ast\ElvisExpression::class, $ast->right);
    }

    // ---- caching -----------------------------------------------------------

    #[Test]
    public function cachesParsedExpressions(): void
    {
        $a = $this->parse('a.b.c');
        $b = $this->parse('a.b.c');
        $this->assertSame($a, $b);
    }

    #[Test]
    public function cachesForOfSeparately(): void
    {
        $a = $this->parse('x of y', ExpressionType::IsIterator);
        $b = $this->parse('x of y', ExpressionType::IsIterator);
        $this->assertSame($a, $b);
    }

    #[Test]
    public function cachesInterpolationResults(): void
    {
        $a = $this->parse('x${y}z', ExpressionType::Interpolation);
        $b = $this->parse('x${y}z', ExpressionType::Interpolation);
        $this->assertSame($a, $b);
    }

    // ---- errors ------------------------------------------------------------

    #[Test]
    public function rejectsEmptyExpression(): void
    {
        $this->expectParseError('', ParseError::InvalidEmpty, ExpressionType::None);
    }

    #[Test]
    public function emptyExpressionReturnsEmptyLiteralForIsFunction(): void
    {
        $ast = $this->parse('', ExpressionType::IsFunction);
        $this->assertInstanceOf(PrimitiveLiteralExpression::class, $ast);
        $this->assertSame('', $ast->value);
    }

    #[Test]
    public function rejectsUnexpectedEnd(): void
    {
        $this->expectParseError('a.', ParseError::ExpectedIdentifier);
    }

    #[Test]
    public function rejectsUnconsumedToken(): void
    {
        $this->expectParseError('a b', ParseError::UnconsumedToken);
    }

    #[Test]
    public function rejectsUnterminatedString(): void
    {
        $this->expectParseError("'abc", ParseError::UnterminatedString);
    }

    #[Test]
    public function rejectsUnterminatedTemplate(): void
    {
        $this->expectParseError('`abc', ParseError::UnterminatedTemplateString);
    }

    #[Test]
    public function rejectsSpreadOperator(): void
    {
        $this->expectParseError('...a', ParseError::NoSpread);
    }

    #[Test]
    public function rejectsNonAssignableLhs(): void
    {
        $this->expectParseError('a + b = c', ParseError::LhsNotAssignable);
    }

    #[Test]
    public function rejectsTrailingConverter(): void
    {
        $this->expectParseError('a |', ParseError::ExpectedConverterIdentifier);
    }

    #[Test]
    public function rejectsTrailingBehavior(): void
    {
        $this->expectParseError('a &', ParseError::ExpectedBehaviorIdentifier);
    }

    #[Test]
    public function rejectsMissingCloseParen(): void
    {
        $this->expectParseError('(a', ParseError::MissingExpectedToken);
    }

    #[Test]
    public function rejectsMissingCloseBracket(): void
    {
        $this->expectParseError('[1, 2', ParseError::MissingExpectedToken);
    }

    #[Test]
    public function rejectsMissingColonInConditional(): void
    {
        $this->expectParseError('a ? b', ParseError::MissingExpectedToken);
    }

    #[Test]
    public function errorMessagesHaveAurCodes(): void
    {
        try {
            $this->parse('a b');
            $this->fail('expected throw');
        } catch (ParserException $e) {
            $this->assertSame(ParseError::UnconsumedToken, $e->errorCode);
            $this->assertStringStartsWith('AUR0156: ', $e->getMessage());
            $this->assertStringContainsString('"b"', $e->getMessage());
            $this->assertStringContainsString('position 3', $e->getMessage());
        }
    }

    #[Test]
    public function parsesDoubleQuestionMark(): void
    {
        $ast = $this->parse('a ?? b');
        $this->assertInstanceOf(BinaryExpression::class, $ast);
        $this->assertSame('??', $ast->operation);
    }

    #[Test]
    public function rejectsDotDot(): void
    {
        $this->expectParseError('a..b', ParseError::ExpectedIdentifier);
    }

    #[Test]
    public function parsesOptionalChainThroughMembers(): void
    {
        $ast = $this->parse('a?.b?.c');
        $this->assertInstanceOf(AccessMemberExpression::class, $ast);
        $this->assertTrue($ast->optional);
        $this->assertTrue($ast->object->optional);
    }

    #[Test]
    public function parseExpressionStaticHelper(): void
    {
        $ast = ExpressionParser::parseExpression('1 + 2');
        $this->assertInstanceOf(BinaryExpression::class, $ast);
    }

    private function expectParseError(string $expr, ParseError $code, ExpressionType $type = ExpressionType::IsProperty): void
    {
        try {
            $this->parse($expr, $type);
        } catch (ParserException $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage());
            return;
        }
        $this->fail("Expected {$code->name} for '{$expr}'");
    }

    #[Test]
    public function parse_cache_is_keyed_by_expression_type(): void
    {
        $parser = new ExpressionParser();
        $prop = $parser->parse('user.name', ExpressionType::IsProperty);
        $fn = $parser->parse('user.name', ExpressionType::IsFunction);
        // same string under two types must not collide on the shared
        // expression cache — the second parse must not reuse the first AST
        $this->assertNotSame($prop, $fn);
        $this->assertInstanceOf(AccessMemberExpression::class, $prop);
        $this->assertInstanceOf(AccessMemberExpression::class, $fn);
        $this->assertSame('user.name', $prop->sourceText);
        $this->assertSame('user.name', $fn->sourceText);
    }
}
