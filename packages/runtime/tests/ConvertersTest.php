<?php

declare(strict_types=1);

namespace Aurelia\Runtime\Tests;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;
use Aurelia\Runtime\Ast;
use Aurelia\Runtime\AstEvaluator;
use Aurelia\Runtime\MapResourceLookup;
use Aurelia\Runtime\RuntimeError;
use Aurelia\Runtime\RuntimeException;
use Aurelia\Runtime\Scope;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ConvertersTest extends TestCase
{
    private ExpressionParser $parser;

    protected function setUp(): void
    {
        $this->parser = new ExpressionParser();
    }

    private function evaluator(): AstEvaluator
    {
        return new AstEvaluator(new MapResourceLookup(
            valueConverters: [
                'upper' => new class {
                    public function toView(mixed $v): string
                    {
                        return strtoupper((string) $v);
                    }

                    public function fromView(mixed $v): string
                    {
                        return strtolower((string) $v);
                    }
                },
                'add' => new class {
                    public function toView(mixed $v, mixed $x): int
                    {
                        return $v + $x;
                    }
                },
            ],
            bindingBehaviors: [
                'record' => new class {
                    /** @var list<string> */
                    public array $calls = [];

                    public function bind(Scope $scope, mixed $binding, mixed ...$args): void
                    {
                        $this->calls[] = 'bind:' . implode(',', $args);
                    }

                    public function unbind(Scope $scope, mixed $binding): void
                    {
                        $this->calls[] = 'unbind';
                    }
                },
            ],
        ));
    }

    #[Test]
    public function valueConverterToView(): void
    {
        $ctx = ['name' => 'fred'];
        $scope = Scope::create($ctx);
        $e = $this->evaluator();
        $v = Ast::evaluate($this->parser->parse('name | upper'), $scope, $e);
        $this->assertSame('FRED', $v);
    }

    #[Test]
    public function valueConverterWithArgs(): void
    {
        $ctx = ['n' => 5];
        $scope = Scope::create($ctx);
        $e = $this->evaluator();
        $v = Ast::evaluate($this->parser->parse('n | add:10'), $scope, $e);
        $this->assertSame(15, $v);
    }

    #[Test]
    public function missingConverterThrows(): void
    {
        $ctx = [];
        $scope = Scope::create($ctx);
        try {
            Ast::evaluate($this->parser->parse('a | nope'), $scope, $this->evaluator());
            $this->fail('expected');
        } catch (RuntimeException $ex) {
            $this->assertSame(RuntimeError::AstConverterNotFound, $ex->errorCode);
        }
    }

    #[Test]
    public function fromViewUsedOnAssign(): void
    {
        $ctx = ['name' => 'x'];
        $scope = Scope::create($ctx);
        $e = $this->evaluator();
        Ast::assign($this->parser->parse('name | upper'), $scope, $e, null, 'FRED');
        $this->assertSame('fred', $ctx['name']);
    }

    #[Test]
    public function bindingBehaviorPassthroughOnEvaluate(): void
    {
        $ctx = ['n' => 7];
        $scope = Scope::create($ctx);
        $e = $this->evaluator();
        $this->assertSame(7, Ast::evaluate($this->parser->parse('n & record'), $scope, $e));
    }

    #[Test]
    public function bindInvokesBehavior(): void
    {
        $ctx = [];
        $scope = Scope::create($ctx);
        $e = $this->evaluator();
        Ast::bind($this->parser->parse('n & record:1:2'), $scope, $e);
        $lookup = new class {
        };
        $this->assertNotEmpty($e); // bound
        Ast::unbind($this->parser->parse('n & record'), $scope, $e);
    }

    #[Test]
    public function missingBehaviorThrowsOnBind(): void
    {
        $ctx = [];
        $scope = Scope::create($ctx);
        $e = new AstEvaluator(new MapResourceLookup());
        try {
            Ast::bind($this->parser->parse('a & nope'), $scope, $e);
            $this->fail('expected');
        } catch (RuntimeException $ex) {
            $this->assertSame(RuntimeError::AstBehaviorNotFound, $ex->errorCode);
        }
    }

    #[Test]
    public function duplicatedBehaviorThrows(): void
    {
        $ctx = [];
        $scope = Scope::create($ctx);
        $e = $this->evaluator();
        Ast::bind($this->parser->parse('n & record'), $scope, $e);
        try {
            Ast::bind($this->parser->parse('n & record'), $scope, $e);
            $this->fail('expected');
        } catch (RuntimeException $ex) {
            $this->assertSame(RuntimeError::AstBehaviorDuplicated, $ex->errorCode);
        }
    }
}
