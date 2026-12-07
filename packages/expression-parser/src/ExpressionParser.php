<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

use Aurelia\ExpressionParser\Ast\CustomExpression;
use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\Ast\ForOfStatement;
use Aurelia\ExpressionParser\Ast\Interpolation;
use Aurelia\ExpressionParser\Ast\PrimitiveLiteralExpression;
use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;

/**
 * Parses binding expressions into AST objects. Parsed expressions are cached
 * per (expression, type) on the parser instance, matching the TS parser.
 */
final class ExpressionParser
{
    /** @var array<string, Expression> */
    private array $expressionLookup = [];

    /** @var array<string, ForOfStatement> */
    private array $forOfLookup = [];

    /** @var array<string, Interpolation|null> */
    private array $interpolationLookup = [];

    public static function register(Container $container): \Aurelia\Kernel\ResolverInterface
    {
        return Registration::singleton(self::class, self::class)->register($container);
    }

    /**
     * @return Expression|ForOfStatement|Interpolation|null
     */
    public function parse(string $expression, ExpressionType|string $expressionType = ExpressionType::IsProperty): Expression|ForOfStatement|Interpolation|null
    {
        $type = is_string($expressionType) ? ExpressionType::from($expressionType) : $expressionType;
        switch ($type) {
            case ExpressionType::IsCustom:
                $c = new CustomExpression($expression);
                $c->sourceText = $expression;
                return $c;
            case ExpressionType::Interpolation:
                if (!array_key_exists($expression, $this->interpolationLookup)) {
                    $parsed = str_contains($expression, '${')
                        ? Parser::parseExpression($expression, $type)
                        : null;
                    $this->interpolationLookup[$expression] = $parsed instanceof Interpolation ? $parsed : null;
                }
                $parsed = $this->interpolationLookup[$expression];
                if ($parsed !== null) {
                    $parsed->sourceText = $expression;
                }
                return $parsed;
            case ExpressionType::IsIterator:
                if (!array_key_exists($expression, $this->forOfLookup)) {
                    $parsed = Parser::parseExpression($expression, $type);
                    if (!$parsed instanceof ForOfStatement) {
                        throw ParserException::create(ParseError::InvalidIdentifierInForOf, $expression);
                    }
                    $this->forOfLookup[$expression] = $parsed;
                }
                $this->forOfLookup[$expression]->sourceText = $expression;
                return $this->forOfLookup[$expression];
            default:
                if ($expression === '') {
                    if ($type === ExpressionType::IsFunction || $type === ExpressionType::IsProperty) {
                        return new PrimitiveLiteralExpression('');
                    }
                    throw ParserException::create(ParseError::InvalidEmpty);
                }
                // the same source text parses differently per type —
                // the cache key must include it
                $cacheKey = $type->value . "\0" . $expression;
                $parsed = $this->expressionLookup[$cacheKey] ??= Parser::parseExpression($expression, $type);
                $parsed->sourceText = $expression;
                return $parsed;
        }
    }

    /**
     * Uncached equivalent of the module-level `parseExpression` export in TS.
     */
    public static function parseExpression(string $expression, ?ExpressionType $expressionType = null): Expression
    {
        $parsed = Parser::parseExpression($expression, $expressionType);
        $parsed->sourceText = $expression;
        return $parsed;
    }
}
