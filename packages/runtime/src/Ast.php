<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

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
use Aurelia\ExpressionParser\Ast\DestructuringAssignmentRestExpression;
use Aurelia\ExpressionParser\Ast\DestructuringAssignmentSingleExpression;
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

/**
 * The AST evaluator, shaped after ast.eval.ts but evaluating under PHP
 * semantics (Operators). There is no observation/connectable layer in the PHP
 * port (server-side rendering is a single pass); the parameter is kept so the
 * call signature matches the TS API.
 */
final class Ast
{
    /**
     * A failed strict lookup can return null when `?.` guards the missing scope.
     */
    private static function isMissingScopeGuarded(Scope $scope, int $ancestor, ?int $optionalAncestor): bool
    {
        if ($optionalAncestor === null) {
            return false;
        }
        if ($optionalAncestor === $ancestor) {
            return true;
        }
        $current = $scope;
        while ($optionalAncestor-- > 0 && $current !== null) {
            $current = $current->parent;
        }
        return $current === null;
    }

    private static function strict(?AstEvaluatorInterface $e): bool
    {
        return $e !== null && $e->isStrict();
    }

    public static function evaluate(Expression $ast, Scope $s, ?AstEvaluatorInterface $e = null, mixed $c = null): mixed
    {
        switch (true) {
            case $ast instanceof AccessThisExpression: {
                $oc = $s->overrideContext;
                $currentScope = $s;
                $i = $ast->ancestor;
                while ($i-- > 0 && $currentScope !== null) {
                    $currentScope = $currentScope->parent;
                }
                return $i < 1 && $currentScope !== null ? $currentScope->bindingContext : null;
            }
            case $ast instanceof AccessBoundaryExpression: {
                $currentScope = $s;
                while ($currentScope !== null && !$currentScope->isBoundary) {
                    $currentScope = $currentScope->parent;
                }
                return $currentScope?->bindingContext;
            }
            case $ast instanceof AccessScopeExpression: {
                $obj = &Scope::getContext($s, $ast->name, $ast->ancestor);
                if ($obj === null) {
                    if (self::strict($e) && !self::isMissingScopeGuarded($s, $ast->ancestor, $ast->optionalAncestor)) {
                        throw RuntimeException::create(RuntimeError::AstNullishMemberAccess, $ast->name, $obj);
                    }
                    return null;
                }
                $evaluatedValue = Operators::getMember($obj, $ast->name);
                if ($evaluatedValue === null) {
                    if ($ast->name === '$host') {
                        throw RuntimeException::create(RuntimeError::AstHostNotFound);
                    }
                    return null;
                }
                return $evaluatedValue;
            }
            case $ast instanceof ArrayLiteralExpression:
                return array_map(static fn (Expression $x): mixed => self::evaluate($x, $s, $e, $c), $ast->elements);
            case $ast instanceof ObjectLiteralExpression: {
                $instance = [];
                foreach ($ast->keys as $i => $key) {
                    $instance[$key] = self::evaluate($ast->values[$i], $s, $e, $c);
                }
                return $instance;
            }
            case $ast instanceof PrimitiveLiteralExpression:
                return $ast->value;
            case $ast instanceof TemplateExpression: {
                $result = $ast->cooked[0];
                foreach ($ast->expressions as $i => $expr) {
                    $result .= Operators::stringify(self::evaluate($expr, $s, $e, $c));
                    $result .= $ast->cooked[$i + 1];
                }
                return $result;
            }
            case $ast instanceof UnaryExpression: {
                $value = self::evaluate($ast->expression, $s, $e, $c);
                switch ($ast->operation) {
                    case 'void':
                        throw RuntimeException::create(RuntimeError::AstUnknownUnaryOperator, $ast->operation);
                    case 'typeof':
                        return Operators::typeOf($value);
                    case '!':
                        return !Operators::truthy($value);
                    case '-':
                        return -$value;
                    case '+':
                        return +$value;
                    case '--':
                        if ($c !== null) {
                            throw RuntimeException::create(RuntimeError::AstIncrementInfiniteLoop);
                        }
                        return self::assign($ast->expression, $s, $e, $c, $value - 1) + $ast->pos;
                    case '++':
                        if ($c !== null) {
                            throw RuntimeException::create(RuntimeError::AstIncrementInfiniteLoop);
                        }
                        return self::assign($ast->expression, $s, $e, $c, $value + 1) - $ast->pos;
                    default:
                        throw RuntimeException::create(RuntimeError::AstUnknownUnaryOperator, $ast->operation);
                }
            }
            case $ast instanceof CallScopeExpression: {
                $context = &Scope::getContext($s, $ast->name, $ast->ancestor);
                if ($context === null) {
                    if (self::strict($e) && !self::isMissingScopeGuarded($s, $ast->ancestor, $ast->optionalAncestor)) {
                        throw RuntimeException::create(RuntimeError::AstNullishMemberAccess, $ast->name, $context);
                    }
                    return null;
                }
                $fn = Operators::getMember($context, $ast->name);
                if (Operators::isCallable($fn)) {
                    return Operators::call($fn, self::evalArgs($ast->args, $s, $e, $c));
                }
                if ($fn === null) {
                    if (self::strict($e) && !$ast->optional) {
                        throw RuntimeException::create(RuntimeError::AstNameIsNotAFunction, $ast->name);
                    }
                    return null;
                }
                throw RuntimeException::create(RuntimeError::AstNameIsNotAFunction, $ast->name);
            }
            case $ast instanceof CallMemberExpression:
            case $ast instanceof CallFunctionExpression: {
                $instance = null;
                $name = null;
                if ($ast instanceof CallMemberExpression) {
                    $instance = self::evaluate($ast->object, $s, $e, $c);
                    $name = $ast->name;
                    if ($instance === null && self::strict($e) && !$ast->optionalMember) {
                        throw RuntimeException::create(RuntimeError::AstNullishMemberAccess, $name, $instance);
                    }
                } else {
                    $access = $ast->func;
                    if (!$access instanceof AccessKeyedExpression) {
                        // free function call
                        $func = self::evaluate($access, $s, $e, $c);
                        if (Operators::isCallable($func)) {
                            return Operators::call($func, self::evalArgs($ast->args, $s, $e, $c));
                        }
                        if ($func === null) {
                            if (!$ast->optional && self::strict($e)) {
                                throw RuntimeException::create(RuntimeError::AstNotAFunction);
                            }
                            return null;
                        }
                        throw RuntimeException::create(RuntimeError::AstNotAFunction);
                    }
                    // keyed callee: obj[key](args)
                    $instance = self::evaluate($access->object, $s, $e, $c);
                    $name = self::evaluate($access->key, $s, $e, $c);
                    if ($instance === null) {
                        if (!$access->optional && self::strict($e)) {
                            throw RuntimeException::create(RuntimeError::AstNullishKeyedAccess, $name, $instance);
                        }
                    }
                }
                $fn = $instance === null ? null : Operators::getMember($instance, is_scalar($name) ? (string) $name : '', true);
                $optionalCall = $ast instanceof CallMemberExpression ? $ast->optionalCall : $ast->optional;
                if ($fn === null && (!self::strict($e) || $optionalCall)) {
                    return null;
                }
                if (!Operators::isCallable($fn)) {
                    throw $ast instanceof CallMemberExpression
                        ? RuntimeException::create(RuntimeError::AstNameIsNotAFunction, (string) $name)
                        : RuntimeException::create(RuntimeError::AstNotAFunction);
                }
                return Operators::call($fn, self::evalArgs($ast->args, $s, $e, $c));
            }
            case $ast instanceof ArrowFunction: {
                return static function (mixed ...$args) use ($ast, $s, $e, $c): mixed {
                    $params = $ast->args;
                    $rest = $ast->rest;
                    $lastIdx = count($params) - 1;
                    $context = [];
                    foreach ($params as $i => $param) {
                        if (!$param instanceof \Aurelia\ExpressionParser\Ast\BindingIdentifier) {
                            continue;
                        }
                        if ($rest && $i === $lastIdx) {
                            $context[$param->name] = array_slice($args, $i);
                        } else {
                            $context[$param->name] = $args[$i] ?? null;
                        }
                    }
                    $functionScope = Scope::fromParent($s, $context);
                    return self::evaluate($ast->body, $functionScope, $e, $c);
                };
            }
            case $ast instanceof AccessMemberExpression: {
                $instance = self::evaluate($ast->object, $s, $e, $c);
                if ($instance === null) {
                    if (!$ast->optional && self::strict($e)) {
                        throw RuntimeException::create(RuntimeError::AstNullishMemberAccess, $ast->name, $instance);
                    }
                    return null;
                }
                return Operators::getMember($instance, $ast->name);
            }
            case $ast instanceof AccessKeyedExpression: {
                $instance = self::evaluate($ast->object, $s, $e, $c);
                $key = self::evaluate($ast->key, $s, $e, $c);
                if ($instance === null) {
                    if (!$ast->optional && self::strict($e)) {
                        throw RuntimeException::create(RuntimeError::AstNullishKeyedAccess, $key, $instance);
                    }
                    return null;
                }
                return Operators::getMember($instance, is_bool($key) ? ($key ? 'true' : 'false') : (is_scalar($key) ? $key : ''));
            }
            case $ast instanceof TaggedTemplateExpression: {
                $results = array_map(static fn (Expression $x): mixed => self::evaluate($x, $s, $e, $c), $ast->expressions);
                $func = self::evaluate($ast->func, $s, $e, $c);
                if (!Operators::isCallable($func)) {
                    throw RuntimeException::create(RuntimeError::AstTaggedNotAFunction);
                }
                return Operators::call($func, [$ast->cooked, ...$results]);
            }
            case $ast instanceof BinaryExpression: {
                $left = $ast->left;
                $right = $ast->right;
                switch ($ast->operation) {
                    case '&&': {
                        $l = self::evaluate($left, $s, $e, $c);
                        return Operators::truthy($l) && Operators::truthy(self::evaluate($right, $s, $e, $c));
                    }
                    case '||': {
                        $l = self::evaluate($left, $s, $e, $c);
                        return Operators::truthy($l) || Operators::truthy(self::evaluate($right, $s, $e, $c));
                    }
                    case '??': {
                        $l = self::evaluate($left, $s, $e, $c);
                        return $l ?? self::evaluate($right, $s, $e, $c);
                    }
                    case '==':
                        return self::evaluate($left, $s, $e, $c) == self::evaluate($right, $s, $e, $c);
                    case '===':
                        return self::evaluate($left, $s, $e, $c) === self::evaluate($right, $s, $e, $c);
                    case '!=':
                        return self::evaluate($left, $s, $e, $c) != self::evaluate($right, $s, $e, $c);
                    case '!==':
                        return self::evaluate($left, $s, $e, $c) !== self::evaluate($right, $s, $e, $c);
                    case 'instanceof': {
                        $r = self::evaluate($right, $s, $e, $c);
                        return Operators::instanceOf(self::evaluate($left, $s, $e, $c), $r);
                    }
                    case 'in': {
                        $r = self::evaluate($right, $s, $e, $c);
                        if (is_array($r) || is_object($r)) {
                            return Operators::in(self::evaluate($left, $s, $e, $c), $r);
                        }
                        return false;
                    }
                    case '+':
                        return Operators::plus(self::evaluate($left, $s, $e, $c), self::evaluate($right, $s, $e, $c));
                    case '-':
                        return self::evaluate($left, $s, $e, $c) - self::evaluate($right, $s, $e, $c);
                    case '*':
                        return self::evaluate($left, $s, $e, $c) * self::evaluate($right, $s, $e, $c);
                    case '/':
                        return self::evaluate($left, $s, $e, $c) / self::evaluate($right, $s, $e, $c);
                    case '%':
                        return self::evaluate($left, $s, $e, $c) % self::evaluate($right, $s, $e, $c);
                    case '**':
                        return self::evaluate($left, $s, $e, $c) ** self::evaluate($right, $s, $e, $c);
                    case '<':
                        return self::evaluate($left, $s, $e, $c) < self::evaluate($right, $s, $e, $c);
                    case '>':
                        return self::evaluate($left, $s, $e, $c) > self::evaluate($right, $s, $e, $c);
                    case '<=':
                        return self::evaluate($left, $s, $e, $c) <= self::evaluate($right, $s, $e, $c);
                    case '>=':
                        return self::evaluate($left, $s, $e, $c) >= self::evaluate($right, $s, $e, $c);
                    default:
                        throw RuntimeException::create(RuntimeError::AstUnknownBinaryOperator, $ast->operation);
                }
            }
            case $ast instanceof ConditionalExpression:
                return Operators::truthy(self::evaluate($ast->condition, $s, $e, $c))
                    ? self::evaluate($ast->yes, $s, $e, $c)
                    : self::evaluate($ast->no, $s, $e, $c);
            case $ast instanceof \Aurelia\ExpressionParser\Ast\ElvisExpression: {
                $l = self::evaluate($ast->left, $s, $e, $c);
                return Operators::truthy($l) ? $l : self::evaluate($ast->right, $s, $e, $c);
            }
            case $ast instanceof AssignExpression: {
                $value = self::evaluate($ast->value, $s, $e, $c);
                if ($ast->op !== '=') {
                    if ($c !== null) {
                        throw RuntimeException::create(RuntimeError::AstIncrementInfiniteLoop);
                    }
                    $target = self::evaluate($ast->target, $s, $e, $c);
                    $value = match ($ast->op) {
                        '/=' => $target / $value,
                        '*=' => $target * $value,
                        '+=' => Operators::plus($target, $value),
                        '-=' => $target - $value,
                        default => throw RuntimeException::create(RuntimeError::AstUnknownBinaryOperator, $ast->op),
                    };
                }
                return self::assign($ast->target, $s, $e, $c, $value);
            }
            case $ast instanceof ValueConverterExpression:
                return $e?->useConverter(
                    $ast->name,
                    'toView',
                    self::evaluate($ast->expression, $s, $e, $c),
                    array_map(static fn (Expression $x): mixed => self::evaluate($x, $s, $e, $c), $ast->args),
                );
            case $ast instanceof BindingBehaviorExpression:
                return self::evaluate($ast->expression, $s, $e, $c);
            case $ast instanceof BindingIdentifier:
                return $ast->name;
            case $ast instanceof ForOfStatement:
                return self::evaluate($ast->iterable, $s, $e, $c);
            case $ast instanceof Interpolation:
                if ($ast->isMulti) {
                    $result = $ast->parts[0];
                    foreach ($ast->expressions as $i => $expr) {
                        $result .= Operators::stringify(self::evaluate($expr, $s, $e, $c));
                        $result .= $ast->parts[$i + 1];
                    }
                    return $result;
                }
                return $ast->parts[0] . Operators::stringify($ast->firstExpression !== null ? self::evaluate($ast->firstExpression, $s, $e, $c) : null) . ($ast->parts[1] ?? '');
            case $ast instanceof DestructuringAssignmentSingleExpression:
            case $ast instanceof DestructuringAssignmentRestExpression:
                return self::evaluate($ast->target, $s, $e, $c);
            case $ast instanceof DestructuringAssignmentExpression && $ast->kind === \Aurelia\ExpressionParser\AstKind::ArrayDestructuring:
                return array_map(static fn (Expression $x): mixed => self::evaluate($x, $s, $e, $c), $ast->list);
            case $ast instanceof CustomExpression:
                return $ast->evaluate($s, $e, $c);
            case $ast instanceof ArrayBindingPattern:
            case $ast instanceof ObjectBindingPattern:
            case $ast instanceof DestructuringAssignmentExpression:
            default:
                return null;
        }
    }

    /**
     * @param list<Expression> $args
     * @return list<mixed>
     */
    private static function evalArgs(array $args, Scope $s, ?AstEvaluatorInterface $e, mixed $c): array
    {
        return array_map(static fn (Expression $x): mixed => self::evaluate($x, $s, $e, $c), $args);
    }

    public static function assign(Expression $ast, Scope $s, ?AstEvaluatorInterface $e, mixed $c, mixed $val): mixed
    {
        switch (true) {
            case $ast instanceof AccessScopeExpression: {
                if ($ast->name === '$host') {
                    throw RuntimeException::create(RuntimeError::AstNoAssignHost);
                }
                $obj = &Scope::getContext($s, $ast->name, $ast->ancestor);
                Operators::setMemberRef($obj, $ast->name, $val);
                return $val;
            }
            case $ast instanceof AccessMemberExpression: {
                $obj = &self::evaluateRef($ast->object, $s, $e, $c);
                if ($obj === null) {
                    if (self::strict($e)) {
                        throw RuntimeException::create(RuntimeError::AstNullishAssignment, $ast->name);
                    }
                    // create an object and assign it to the owning property of the ast
                    $newObj = [$ast->name => $val];
                    self::assign($ast->object, $s, $e, $c, $newObj);
                } elseif (is_array($obj) || is_object($obj)) {
                    Operators::setMemberRef($obj, $ast->name, $val);
                } else {
                    // primitives: property assignment does nothing (matches JS)
                }
                return $val;
            }
            case $ast instanceof AccessKeyedExpression: {
                $instance = &self::evaluateRef($ast->object, $s, $e, $c);
                $key = self::evaluate($ast->key, $s, $e, $c);
                if ($instance === null) {
                    if (self::strict($e)) {
                        throw RuntimeException::create(RuntimeError::AstNullishAssignment, $key);
                    }
                    $newObj = [is_scalar($key) ? (string) $key : '' => $val];
                    self::assign($ast->object, $s, $e, $c, $newObj);
                    return $val;
                }

                Operators::setMemberRef($instance, is_scalar($key) ? (is_bool($key) ? ($key ? 'true' : 'false') : (is_float($key) ? (int) $key : $key)) : '', $val);
                return $val;
            }
            case $ast instanceof AssignExpression:
                self::assign($ast->value, $s, $e, $c, $val);
                return self::assign($ast->target, $s, $e, $c, $val);
            case $ast instanceof ValueConverterExpression: {
                $val = $e?->useConverter(
                    $ast->name,
                    'fromView',
                    $val,
                    array_map(static fn (Expression $x): mixed => self::evaluate($x, $s, $e, $c), $ast->args),
                );
                return self::assign($ast->expression, $s, $e, $c, $val);
            }
            case $ast instanceof BindingBehaviorExpression:
                return self::assign($ast->expression, $s, $e, $c, $val);
            case $ast instanceof DestructuringAssignmentExpression: {
                foreach ($ast->list as $item) {
                    switch (true) {
                        case $item instanceof DestructuringAssignmentSingleExpression:
                        case $item instanceof DestructuringAssignmentRestExpression:
                            self::assign($item, $s, $e, $c, $val);
                            break;
                        default: {
                            if (!is_array($val) && !is_object($val)) {
                                throw RuntimeException::create(RuntimeError::AstDestructNull);
                            }
                            $bc = $val;
                            $source = $item->source !== null
                                ? self::evaluate($item->source, Scope::create($bc), $e, null)
                                : null;
                            if ($source === null && $item->initializer !== null) {
                                $source = self::evaluate($item->initializer, $s, $e, null);
                            }
                            self::assign($item, $s, $e, $c, $source);
                            break;
                        }
                    }
                }
                return $val;
            }
            case $ast instanceof DestructuringAssignmentSingleExpression: {
                if ($val === null) {
                    return null;
                }
                if (!is_array($val) && !is_object($val)) {
                    throw RuntimeException::create(RuntimeError::AstDestructNull);
                }
                $bc = $val;
                $source = self::evaluate($ast->source, Scope::create($bc), $e, $c);
                if ($source === null && $ast->initializer !== null) {
                    $source = self::evaluate($ast->initializer, $s, $e, $c);
                }
                self::assign($ast->target, $s, $e, $c, $source);
                return $val;
            }
            case $ast instanceof DestructuringAssignmentRestExpression: {
                if ($val === null) {
                    return null;
                }
                if (!is_array($val) && !is_object($val)) {
                    throw RuntimeException::create(RuntimeError::AstDestructNull);
                }
                $indexOrProperties = $ast->indexOrProperties;
                if (is_int($indexOrProperties)) {
                    if (!is_array($val) || !Operators::isList($val)) {
                        throw RuntimeException::create(RuntimeError::AstDestructNull);
                    }
                    $restValue = array_slice($val, $indexOrProperties);
                } else {
                    $restValue = [];
                    $vars = is_array($val) ? $val : get_object_vars($val);
                    foreach ($vars as $k => $v) {
                        if (!in_array((string) $k, $indexOrProperties, true)) {
                            $restValue[$k] = $v;
                        }
                    }
                }
                self::assign($ast->target, $s, $e, $c, $restValue);
                return $val;
            }
            case $ast instanceof CustomExpression:
                return $ast->assign($s, $e, $val);
            default:
                return null;
        }
    }

    /**
     * Evaluate an expression to a writable reference where possible. Arrays
     * reached through scope contexts are bound by reference so member/keyed
     * assignment writes back to the owning array.
     */
    private static function &evaluateRef(Expression $ast, Scope $s, ?AstEvaluatorInterface $e, mixed $c): mixed
    {
        if ($ast instanceof AccessScopeExpression) {
            $ctx = &Scope::getContext($s, $ast->name, $ast->ancestor);
            if (is_array($ctx)) {
                return $ctx[$ast->name];
            }
            if (is_object($ctx)) {
                $v = $ctx->{$ast->name} ?? null;
                return $v;
            }
            $null = null;
            return $null;
        }
        if ($ast instanceof AccessMemberExpression) {
            $obj = &self::evaluateRef($ast->object, $s, $e, $c);
            if (is_array($obj)) {
                return $obj[$ast->name];
            }
            if (is_object($obj)) {
                $v = $obj->{$ast->name} ?? null;
                return $v;
            }
            $null = null;
            return $null;
        }
        if ($ast instanceof AccessThisExpression) {
            $currentScope = $s;
            $i = $ast->ancestor;
            while ($i-- > 0 && $currentScope !== null) {
                $currentScope = $currentScope->parent;
            }
            if ($currentScope !== null && $i < 1) {
                return $currentScope->bindingContext;
            }
            $null = null;
            return $null;
        }
        if ($ast instanceof AccessKeyedExpression) {
            $obj = &self::evaluateRef($ast->object, $s, $e, $c);
            $key = self::evaluate($ast->key, $s, $e, $c);
            if (is_array($obj)) {
                $k = is_scalar($key) ? (string) $key : '';
                $k2 = is_numeric($k) && (string) (int) $k === $k ? (int) $k : $k;
                return $obj[$k2];
            }
            if (is_object($obj) && is_scalar($key)) {
                $v = $obj->{(string) $key} ?? null;
                return $v;
            }
            $null = null;
            return $null;
        }
        $v = self::evaluate($ast, $s, $e, $c);
        return $v;
    }

    public static function bind(Expression $ast, Scope $s, AstEvaluatorInterface $b): void
    {
        switch (true) {
            case $ast instanceof BindingBehaviorExpression: {
                $b->bindBehavior(
                    $ast->name,
                    $s,
                    array_map(static fn (Expression $x): mixed => self::evaluate($x, $s, $b, null), $ast->args),
                );
                self::bind($ast->expression, $s, $b);
                break;
            }
            case $ast instanceof ValueConverterExpression: {
                $b->bindConverter($ast->name);
                self::bind($ast->expression, $s, $b);
                break;
            }
            case $ast instanceof ForOfStatement:
                self::bind($ast->iterable, $s, $b);
                break;
            case $ast instanceof Interpolation:
                foreach ($ast->expressions as $expr) {
                    self::bind($expr, $s, $b);
                }
                break;
            case $ast instanceof CustomExpression:
                $ast->bind($s, $b);
                break;
        }
    }

    public static function unbind(Expression $ast, Scope $s, AstEvaluatorInterface $b): void
    {
        switch (true) {
            case $ast instanceof BindingBehaviorExpression: {
                $b->unbindBehavior($ast->name, $s);
                self::unbind($ast->expression, $s, $b);
                break;
            }
            case $ast instanceof ValueConverterExpression: {
                $b->unbindConverter($ast->name);
                self::unbind($ast->expression, $s, $b);
                break;
            }
            case $ast instanceof ForOfStatement:
                self::unbind($ast->iterable, $s, $b);
                break;
            case $ast instanceof Interpolation:
                foreach ($ast->expressions as $expr) {
                    self::unbind($expr, $s, $b);
                }
                break;
            case $ast instanceof CustomExpression:
                $ast->unbind($s, $b);
                break;
        }
    }
}
