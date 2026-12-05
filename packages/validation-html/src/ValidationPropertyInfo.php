<?php

declare(strict_types=1);

namespace Aurelia\ValidationHtml;

use Aurelia\ExpressionParser\Ast\AccessKeyedExpression;
use Aurelia\ExpressionParser\Ast\AccessMemberExpression;
use Aurelia\ExpressionParser\Ast\BindingBehaviorExpression;
use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\Ast\ValueConverterExpression;
use Aurelia\Runtime\Ast;
use Aurelia\Runtime\Scope;
use Aurelia\RuntimeHtml\Binding\Binding;

/**
 * Derives `(object, propertyName)` for a `& validate`-marked binding by
 * walking its AST down to the access-scope root.
 */
final class ValidationPropertyInfo
{
    public static function get(Binding $binding, BindingInfo $info): ?PropertyInfo
    {
        if ($info->propertyInfo !== null) {
            return $info->propertyInfo;
        }
        $ast = $binding->ast();
        if ($ast === null) {
            return null;
        }
        $resolved = self::fromExpression($ast, $info->scope, $binding);
        if ($resolved === null) {
            return null;
        }
        return $info->propertyInfo = new PropertyInfo($resolved[0], $resolved[1]);
    }

    /**
     * Whether the expression chain contains a `& validate` behavior.
     */
    public static function hasValidateBehavior(\Aurelia\ExpressionParser\Ast\Expression $expr): bool
    {
        while ($expr instanceof \Aurelia\ExpressionParser\Ast\BindingBehaviorExpression
            || $expr instanceof \Aurelia\ExpressionParser\Ast\ValueConverterExpression) {
            if ($expr instanceof \Aurelia\ExpressionParser\Ast\BindingBehaviorExpression && $expr->name === 'validate') {
                return true;
            }
            $expr = $expr->expression;
        }
        return false;
    }

    /**
     * Same walk over a raw AST + scope — used by `validation-errors` to
     * match descendant `& validate` instructions at bind time.
     *
     * @return array{0: object, 1: string}|null
     */
    public static function fromExpression(Expression $expression, Scope $scope, ?Binding $evaluator = null): ?array
    {
        $propertyName = '';
        while (true) {
            if ($expression instanceof BindingBehaviorExpression || $expression instanceof ValueConverterExpression) {
                $expression = $expression->expression;
                continue;
            }
            $memberName = null;
            if ($expression instanceof AccessMemberExpression) {
                $memberName = $expression->name;
            } elseif ($expression instanceof AccessKeyedExpression) {
                $key = Ast::evaluate($expression->key, $scope, $evaluator);
                $memberName = '[' . $key . ']';
            }
            if ($memberName === null) {
                break;
            }
            $separator = str_starts_with($propertyName, '[') ? '' : '.';
            $propertyName = $propertyName === '' ? $memberName : $memberName . $separator . $propertyName;
            $expression = $expression->object ?? null;
            if ($expression === null) {
                return null;
            }
        }
        if ($propertyName === '') {
            return null;
        }
        $object = Ast::evaluate($expression, $scope, $evaluator);
        return is_object($object) ? [$object, $propertyName] : null;
    }
}
