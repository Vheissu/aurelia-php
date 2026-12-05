<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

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
use Aurelia\ExpressionParser\Ast\DestructuringAssignmentSingleExpression;
use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\Ast\ForOfStatement;
use Aurelia\ExpressionParser\Ast\Interpolation;
use Aurelia\ExpressionParser\Ast\ElvisExpression;
use Aurelia\ExpressionParser\Ast\ObjectBindingPattern;
use Aurelia\ExpressionParser\Ast\ObjectLiteralExpression;
use Aurelia\ExpressionParser\Ast\PrimitiveLiteralExpression;
use Aurelia\ExpressionParser\Ast\TaggedTemplateExpression;
use Aurelia\ExpressionParser\Ast\TemplateExpression;
use Aurelia\ExpressionParser\Ast\UnaryExpression;
use Aurelia\ExpressionParser\Ast\ValueConverterExpression;

/**
 * The recursive-descent binding-expression parser. A 1:1 port of the TS parser;
 * like the TS module-level scanner state, all parse state lives in statics and
 * is reset for every top-level parse. NOT re-entrant across parse() calls.
 *
 * @internal
 */
final class Parser
{
    private static string $input = '';
    /** @var list<int> code points */
    private static array $codes = [];
    private static int $index = 0;
    private static int $length = 0;
    private static int $scopeDepth = 0;
    private static int $startIndex = 0;
    private static int $currentToken = Token::EOF;
    private static string|int|float $tokenValue = '';
    private static int $currentChar = Char::Invalid;
    private static bool $assignable = true;
    private static bool $optional = false;
    private static bool $accessGlobal = true;
    private static int $semicolonIndex = -1;

    /** @var array<int, ?callable(): ?int> */
    private static array $charScanners = [];
    /** @var array<int, mixed> */
    private static array $idParts = [];
    /** @var array<string, int> */
    private static array $keywordLookup = [];
    /** @var array<int, mixed> */
    private static array $tokenValues = [];
    private static bool $initialized = false;

    private static PrimitiveLiteralExpression $false;
    private static PrimitiveLiteralExpression $true;
    private static PrimitiveLiteralExpression $null;
    private static PrimitiveLiteralExpression $undefined;
    private static AccessThisExpression $thisExpr;
    private static AccessThisExpression $parentExpr;
    private static AccessBoundaryExpression $boundary;

    private static function init(): void
    {
        if (self::$initialized) {
            return;
        }
        self::$initialized = true;
        self::$false = new PrimitiveLiteralExpression(false);
        self::$true = new PrimitiveLiteralExpression(true);
        self::$null = new PrimitiveLiteralExpression(null);
        self::$undefined = new PrimitiveLiteralExpression(null);
        self::$thisExpr = new AccessThisExpression(0);
        self::$parentExpr = new AccessThisExpression(1);
        self::$boundary = new AccessBoundaryExpression();


        self::$tokenValues = [
            self::$false, self::$true, self::$null, self::$undefined, 'new', 'this', '$this', null /* '$host' */, '$parent',
            '(', '{', '.', '..', '...', '?.', '}', ')', ',', '[', ']', ':', ';', '?', '\'', '"',
            '&', '|', '??', '||', '&&', '==', '!=', '===', '!==', '<', '>',
            '<=', '>=', 'in', 'instanceof', '+', '-', 'typeof', 'void', '*', '%', '/', '**', '=', '!',
            Token::TemplateTail, Token::TemplateContinuation,
            'of', '=>', '+=', '-=', '*=', '/=', '++', '--',
        ];

        self::$keywordLookup = [
            'true' => Token::TrueKeyword,
            'null' => Token::NullKeyword,
            'false' => Token::FalseKeyword,
            'undefined' => Token::UndefinedKeyword,
            'new' => Token::NewKeyword,
            'this' => Token::AccessBoundary,
            '$this' => Token::ThisScope,
            '$parent' => Token::ParentScope,
            'in' => Token::InKeyword,
            'instanceof' => Token::InstanceOfKeyword,
            'typeof' => Token::TypeofKeyword,
            'void' => Token::VoidKeyword,
            'of' => Token::OfKeyword,
        ];

        // Ranges of code points in pairs of 2 where the second value is exclusive
        // (single values have a 0 second value). Ported from generate-unicode.js output.
        $asciiIdPart = [0x24, 0, 0x30, 0x3A, 0x41, 0x5B, 0x5F, 0, 0x61, 0x7B];
        $idStart = [0x24, 0, 0x41, 0x5B, 0x5F, 0, 0x61, 0x7B, 0xAA, 0, 0xBA, 0, 0xC0, 0xD7, 0xD8, 0xF7, 0xF8, 0x2B9, 0x2E0, 0x2E5, 0x1D00, 0x1D26, 0x1D2C, 0x1D5D, 0x1D62, 0x1D66, 0x1D6B, 0x1D78, 0x1D79, 0x1DBF, 0x1E00, 0x1F00, 0x2071, 0, 0x207F, 0, 0x2090, 0x209D, 0x212A, 0x212C, 0x2132, 0, 0x214E, 0, 0x2160, 0x2189, 0x2C60, 0x2C80, 0xA722, 0xA788, 0xA78B, 0xA7AF, 0xA7B0, 0xA7B8, 0xA7F7, 0xA800, 0xAB30, 0xAB5B, 0xAB5C, 0xAB65, 0xFB00, 0xFB07, 0xFF21, 0xFF3B, 0xFF41, 0xFF5B];
        $digit = [0x30, 0x3A];
        $skip = [0, 0x21, 0x7F, 0xA1];

        self::$idParts = array_fill(0, 0xFFFF, 0);
        self::decompressSet(self::$idParts, $idStart);
        self::decompressSet(self::$idParts, $digit);

        $scanners = array_fill(0, 0xFFFF, static fn (): int => throw self::unexpectedCharacter());
        self::decompress($scanners, $skip, static function (): ?int {
            self::nextChar();
            return null;
        });
        self::decompress($scanners, $idStart, static fn (): int => self::scanIdentifier());
        self::decompress($scanners, $digit, static fn (): int => self::scanNumber(false));

        $scanners[Char::DoubleQuote] = $scanners[Char::SingleQuote] = static fn (): int => self::scanString();
        $scanners[Char::Backtick] = static fn (): int => self::scanTemplate();

        // !, !=, !==
        $scanners[Char::Exclamation] = static function (): int {
            if (self::nextChar() !== Char::Equals) {
                return Token::Exclamation;
            }
            if (self::nextChar() !== Char::Equals) {
                return Token::ExclamationEquals;
            }
            self::nextChar();
            return Token::ExclamationEqualsEquals;
        };

        // =, ==, ===, =>
        $scanners[Char::Equals] = static function (): int {
            if (self::nextChar() === Char::GreaterThan) {
                self::nextChar();
                return Token::Arrow;
            }
            if (self::$currentChar !== Char::Equals) {
                return Token::Equals;
            }
            if (self::nextChar() !== Char::Equals) {
                return Token::EqualsEquals;
            }
            self::nextChar();
            return Token::EqualsEqualsEquals;
        };

        // &, &&
        $scanners[Char::Ampersand] = static function (): int {
            if (self::nextChar() !== Char::Ampersand) {
                return Token::Ampersand;
            }
            self::nextChar();
            return Token::AmpersandAmpersand;
        };

        // |, ||
        $scanners[Char::Bar] = static function (): int {
            if (self::nextChar() !== Char::Bar) {
                return Token::Bar;
            }
            self::nextChar();
            return Token::BarBar;
        };

        // ?, ??, ?.
        $scanners[Char::Question] = static function (): int {
            if (self::nextChar() === Char::Dot) {
                $peek = self::charCodeAt(self::$index + 1);
                if ($peek <= Char::Zero || $peek >= Char::Nine) {
                    self::nextChar();
                    return Token::QuestionDot;
                }
                return Token::Question;
            }
            if (self::$currentChar !== Char::Question) {
                return Token::Question;
            }
            self::nextChar();
            return Token::QuestionQuestion;
        };

        // ., .., ...
        $scanners[Char::Dot] = static function (): int {
            if (self::nextChar() <= Char::Nine && self::$currentChar >= Char::Zero) {
                return self::scanNumber(true);
            }
            if (self::$currentChar === Char::Dot) {
                if (self::nextChar() !== Char::Dot) {
                    return Token::DotDot;
                }
                self::nextChar();
                return Token::DotDotDot;
            }
            return Token::Dot;
        };

        // <, <=
        $scanners[Char::LessThan] = static function (): int {
            if (self::nextChar() !== Char::Equals) {
                return Token::LessThan;
            }
            self::nextChar();
            return Token::LessThanEquals;
        };

        // >, >=
        $scanners[Char::GreaterThan] = static function (): int {
            if (self::nextChar() !== Char::Equals) {
                return Token::GreaterThan;
            }
            self::nextChar();
            return Token::GreaterThanEquals;
        };

        $returnToken = static function (int $token): \Closure {
            return static function () use ($token): int {
                self::nextChar();
                return $token;
            };
        };

        // *, *=, **
        $scanners[Char::Asterisk] = static function (): int {
            if (self::nextChar() === Char::Equals) {
                self::nextChar();
                return Token::AsteriskEquals;
            }
            if (self::$currentChar === Char::Asterisk) {
                self::nextChar();
                return Token::AsteriskAsterisk;
            }
            return Token::Asterisk;
        };

        // +, +=, ++
        $scanners[Char::Plus] = static function (): int {
            if (self::nextChar() === Char::Plus) {
                self::nextChar();
                return Token::PlusPlus;
            }
            if (self::$currentChar !== Char::Equals) {
                return Token::Plus;
            }
            self::nextChar();
            return Token::PlusEquals;
        };

        // -, -=, --
        $scanners[Char::Minus] = static function (): int {
            if (self::nextChar() === Char::Minus) {
                self::nextChar();
                return Token::MinusMinus;
            }
            if (self::$currentChar !== Char::Equals) {
                return Token::Minus;
            }
            self::nextChar();
            return Token::MinusEquals;
        };

        // /, /=
        $scanners[Char::Slash] = static function (): int {
            if (self::nextChar() !== Char::Equals) {
                return Token::Slash;
            }
            self::nextChar();
            return Token::SlashEquals;
        };

        $scanners[Char::Percent] = $returnToken(Token::Percent);
        $scanners[Char::OpenParen] = $returnToken(Token::OpenParen);
        $scanners[Char::CloseParen] = $returnToken(Token::CloseParen);
        $scanners[Char::Comma] = $returnToken(Token::Comma);
        $scanners[Char::Colon] = $returnToken(Token::Colon);
        $scanners[Char::Semicolon] = $returnToken(Token::Semicolon);
        $scanners[Char::OpenBracket] = $returnToken(Token::OpenBracket);
        $scanners[Char::CloseBracket] = $returnToken(Token::CloseBracket);
        $scanners[Char::OpenBrace] = $returnToken(Token::OpenBrace);
        $scanners[Char::CloseBrace] = $returnToken(Token::CloseBrace);

        self::$charScanners = $scanners;
    }

    /**
     * @param array<int, mixed> $lookup
     * @param array<int, int> $compressed
     */
    private static function decompress(array &$lookup, array $compressed, mixed $value): void
    {
        $rangeCount = count($compressed);
        for ($i = 0; $i < $rangeCount; $i += 2) {
            $start = $compressed[$i];
            $end = $compressed[$i + 1];
            $end = $end > 0 ? $end : $start + 1;
            for ($ch = $start; $ch < $end; $ch++) {
                $lookup[$ch] = $value;
            }
        }
    }

    /**
     * @param array<int, mixed> $set
     * @param array<int, int> $compressed
     */
    private static function decompressSet(array &$set, array $compressed): void
    {
        self::decompress($set, $compressed, 1);
    }

    public static function parseExpression(string $input, ?ExpressionType $expressionType = null): Expression
    {
        self::init();
        self::$input = $input;
        self::$codes = array_map(static fn (string $ch): int => mb_ord($ch, 'UTF-8'), mb_str_split($input));
        self::$index = 0;
        self::$length = count(self::$codes);
        self::$scopeDepth = 0;
        self::$startIndex = 0;
        self::$currentToken = Token::EOF;
        self::$tokenValue = '';
        self::$currentChar = self::charCodeAt(0);
        self::$assignable = true;
        self::$optional = false;
        self::$accessGlobal = true;
        self::$semicolonIndex = -1;
        return self::parse(Precedence::Variadic->value, $expressionType ?? ExpressionType::IsProperty);
    }

    private static function charCodeAt(int $index): int
    {
        return self::$codes[$index] ?? Char::Invalid;
    }

    private static function tokenRaw(): string
    {
        return mb_substr(self::$input, self::$startIndex, self::$index - self::$startIndex);
    }

    private static function accessThis(int $ancestor): AccessThisExpression
    {
        return $ancestor === 0 ? self::$thisExpr : ($ancestor === 1 ? self::$parentExpr : new AccessThisExpression($ancestor));
    }

    // This is performance-critical code which follows a subset of the well-known ES spec.
    // For reference, most of the parsing logic is based on: https://tc39.github.io/ecma262/#sec-ecmascript-language-expressions
    private static function parse(int $minPrecedence, ExpressionType $expressionType): Expression
    {
        if ($expressionType === ExpressionType::IsCustom) {
            return new CustomExpression(self::$input);
        }

        if (self::$index === 0) {
            if ($expressionType === ExpressionType::Interpolation) {
                return self::parseInterpolation() ?? throw self::unconsumedToken();
            }
            self::nextToken();
            if ((self::$currentToken & Token::ExpressionTerminal) !== 0) {
                throw self::invalidStartOfExpression();
            }
        }

        self::$assignable = Precedence::Binary->value > $minPrecedence;
        self::$optional = false;
        self::$accessGlobal = Precedence::LeftHandSide->value > $minPrecedence;
        $optionalThisTail = false;
        $optionalAncestor = null;
        /** @var Expression|null $result */
        $result = null;
        $ancestor = 0;

        if ((self::$currentToken & Token::UnaryOp) !== 0) {
            /**
             * parseUnaryExpression
             * https://tc39.github.io/ecma262/#sec-unary-operators
             */
            /** @var string $op */
            $op = self::$tokenValues[self::$currentToken & Token::Type];
            if ($op === 'void') {
                throw ParserException::create(ParseError::VoidKeywordNotSupported, self::$input);
            }
            self::nextToken();
            $result = new UnaryExpression($op, self::parse(Precedence::LeftHandSide->value, $expressionType));
            self::$assignable = false;
        } else {
            /**
             * parsePrimaryExpression
             * https://tc39.github.io/ecma262/#sec-primary-expression
             */
            switch (self::$currentToken) {
                    case Token::ParentScope: // $parent
                        $ancestor = self::$scopeDepth;
                        self::$assignable = false;
                        self::$accessGlobal = false;
                        do {
                            self::nextToken();
                            ++$ancestor;
                            switch (self::$currentToken) {
                                case Token::Dot:
                                    self::nextToken();
                                    if ((self::$currentToken & Token::IdentifierName) === 0) {
                                        throw self::expectedIdentifier();
                                    }
                                    break;
                                case Token::DotDot:
                                case Token::DotDotDot:
                                    throw self::expectedIdentifier();
                                case Token::QuestionDot:
                                    self::$optional = true;
                                    $optionalAncestor = $ancestor;
                                    self::nextToken();
                                    if ((self::$currentToken & Token::IdentifierName) === 0) {
                                        $result = self::accessThis($ancestor);
                                        $optionalThisTail = true;
                                        break 3; // break primary
                                    }
                                    break;
                                default:
                                    if ((self::$currentToken & Token::AccessScopeTerminal) !== 0) {
                                        $result = self::accessThis($ancestor);
                                        break 3; // break primary
                                    }
                                    throw self::invalidMemberExpression();
                            }
                        } while (self::$currentToken === Token::ParentScope);
                        // falls through
                    case Token::Identifier: { // identifier
                        /** @var string $id */
                        $id = self::$tokenValue;
                        if ($expressionType === ExpressionType::IsIterator) {
                            $result = new BindingIdentifier($id);
                        } elseif (self::$accessGlobal && $id === 'import') {
                            throw self::unexpectedImportKeyword();
                        } else {
                            $result = new AccessScopeExpression($id, $ancestor, $optionalAncestor);
                        }
                        self::$assignable = !self::$optional;
                        self::nextToken();
                        if (self::consumeOpt(Token::Arrow)) {
                            if (self::$currentToken === Token::OpenBrace) {
                                throw self::functionBodyInArrowFn();
                            }
                            $optSave = self::$optional;
                            $depthSave = self::$scopeDepth;
                            ++self::$scopeDepth;
                            $body = self::parse(Precedence::Assign->value, ExpressionType::None);
                            self::$optional = $optSave;
                            self::$scopeDepth = $depthSave;
                            self::$assignable = false;
                            $result = new ArrowFunction([new BindingIdentifier($id)], $body);
                        }
                        break;
                    }
                    case Token::DotDot:
                        throw self::unexpectedDoubleDot();
                    case Token::DotDotDot:
                        throw self::invalidSpreadOp();
                    case Token::ThisScope: // $this
                        self::$assignable = false;
                        self::nextToken();
                        $result = self::accessThis(self::$scopeDepth);
                        break;
                    case Token::AccessBoundary: // this
                        self::$assignable = false;
                        self::nextToken();
                        $result = self::$boundary;
                        break;
                    case Token::OpenParen:
                        $result = self::parseCoverParenthesizedExpressionAndArrowParameterList($expressionType);
                        break;
                    case Token::OpenBracket:
                        // Only an iterator declaration is a binding pattern; text elsewhere is unrelated.
                        $result = $expressionType === ExpressionType::IsIterator ? self::parseArrayDestructuring() : self::parseArrayLiteralExpression($expressionType);
                        break;
                    case Token::OpenBrace:
                        $result = self::parseObjectLiteralExpression($expressionType);
                        break;
                    case Token::TemplateTail:
                        $result = new TemplateExpression([(string) self::$tokenValue], []);
                        self::$assignable = false;
                        self::nextToken();
                        break;
                    case Token::TemplateContinuation:
                        $result = self::parseTemplate($expressionType, $result, false);
                        break;
                    case Token::StringLiteral:
                    case Token::NumericLiteral:
                        $result = new PrimitiveLiteralExpression(self::$tokenValue);
                        self::$assignable = false;
                        self::nextToken();
                        break;
                    case Token::NullKeyword:
                    case Token::UndefinedKeyword:
                    case Token::TrueKeyword:
                    case Token::FalseKeyword:
                        /** @var PrimitiveLiteralExpression $result */
                        $result = self::$tokenValues[self::$currentToken & Token::Type];
                        self::$assignable = false;
                        self::nextToken();
                        break;
                    case Token::NewKeyword:
                        throw ParserException::create(ParseError::NewKeywordNotSupported, self::$input);
                    default:
                        if (self::$index >= self::$length) {
                            throw self::unexpectedEndOfExpression();
                        } else {
                            throw self::unconsumedToken();
                        }
                }
            }

            if ($expressionType === ExpressionType::IsIterator) {
                return self::parseForOfStatement($result);
            }

            switch (self::$currentToken) {
                case Token::PlusPlus:
                case Token::MinusMinus:
                    /** @var string $op */
                    $op = self::$tokenValues[self::$currentToken & Token::Type];
                    $result = new UnaryExpression($op, $result, 1);
                    self::nextToken();
                    self::$assignable = false;
                    break;
            }
            if (Precedence::LeftHandSide->value < $minPrecedence) {
                return $result;
            }

            if (self::$currentToken === Token::DotDot || self::$currentToken === Token::DotDotDot) {
                throw self::expectedIdentifier();
            }

            if ($result instanceof AccessThisExpression) {
                switch (self::$currentToken) {
                    case Token::QuestionDot:
                        self::$optional = true;
                        self::$assignable = false;
                        self::nextToken();
                        if ((self::$currentToken & Token::OptionalSuffix) === 0) {
                            throw self::unexpectedTokenInOptionalChain();
                        }

                        if ((self::$currentToken & Token::IdentifierName) !== 0) {
                            // The current scope always exists, so `$this?.name` keeps the ordinary named-access shape.
                            $result = new AccessScopeExpression((string) self::$tokenValue, $result->ancestor, $result->ancestor === 0 ? null : $result->ancestor);
                            self::nextToken();
                        } elseif (self::$currentToken === Token::OpenParen) {
                            $result = new CallFunctionExpression($result, self::parseArguments(), true);
                        } elseif (self::$currentToken === Token::OpenBracket) {
                            $result = self::parseKeyedExpression($result, true);
                        } else {
                            throw self::invalidTaggedTemplateOnOptionalChain();
                        }
                        break;
                    case Token::Dot:
                        self::$assignable = !self::$optional;
                        self::nextToken();
                        if ((self::$currentToken & Token::IdentifierName) === 0) {
                            throw self::expectedIdentifier();
                        }
                        $result = new AccessScopeExpression((string) self::$tokenValue, $result->ancestor);
                        self::nextToken();
                        break;
                    case Token::DotDot:
                    case Token::DotDotDot:
                        throw self::expectedIdentifier();
                    case Token::OpenParen:
                        $result = new CallFunctionExpression($result, self::parseArguments(), $optionalThisTail);
                        break;
                    case Token::OpenBracket:
                        $result = self::parseKeyedExpression($result, $optionalThisTail);
                        break;
                    case Token::TemplateTail:
                        $result = self::createTemplateTail($result);
                        break;
                    case Token::TemplateContinuation:
                        $result = self::parseTemplate($expressionType, $result, true);
                        break;
                }
            }

            /**
             * parseMemberExpression / parseCallExpression
             * https://tc39.github.io/ecma262/#sec-left-hand-side-expressions
             */
            while ((self::$currentToken & Token::LeftHandSide) > 0) {
                switch (self::$currentToken) {
                    case Token::QuestionDot:
                        $result = self::parseOptionalChainLHS($result);
                        break;
                    case Token::Dot:
                        self::nextToken();
                        if ((self::$currentToken & Token::IdentifierName) === 0) {
                            throw self::expectedIdentifier();
                        }
                        $result = self::parseMemberExpressionLHS($result, false);
                        break;
                    case Token::DotDot:
                    case Token::DotDotDot:
                        throw self::expectedIdentifier();
                    case Token::OpenParen:
                        if (Precedence::Member->value === $minPrecedence) {
                            return $result;
                        }
                        if ($result instanceof AccessScopeExpression) {
                            // Parentheses end the receiver's optional chain: `(scope?.method)()` still attempts the call.
                            $callOptionalAncestor = self::$optional ? $result->optionalAncestor : null;
                            $result = new CallScopeExpression($result->name, self::parseArguments(), $result->ancestor, false, $callOptionalAncestor);
                        } elseif ($result instanceof AccessMemberExpression) {
                            $result = new CallMemberExpression($result->object, $result->name, self::parseArguments(), $result->optional, false);
                        } else {
                            $result = new CallFunctionExpression($result, self::parseArguments(), false);
                        }
                        break;
                    case Token::OpenBracket:
                        $result = self::parseKeyedExpression($result, false);
                        break;
                    case Token::TemplateTail:
                        if (self::$optional) {
                            throw self::invalidTaggedTemplateOnOptionalChain();
                        }
                        $result = self::createTemplateTail($result);
                        break;
                    case Token::TemplateContinuation:
                        if (self::$optional) {
                            throw self::invalidTaggedTemplateOnOptionalChain();
                        }
                        $result = self::parseTemplate($expressionType, $result, true);
                        break;
                }
        }

        if (self::$currentToken === Token::DotDot || self::$currentToken === Token::DotDotDot) {
            throw self::expectedIdentifier();
        }

        if (Precedence::Binary->value < $minPrecedence) {
            return $result;
        }

        /**
         * parseBinaryExpression
         * https://tc39.github.io/ecma262/#sec-multiplicative-operators
         */
        while ((self::$currentToken & Token::BinaryOp) > 0) {
            $opToken = self::$currentToken;
            if (($opToken & Token::Precedence) <= $minPrecedence) {
                break;
            }
            self::nextToken();
            /** @var string $operation */
            $operation = self::$tokenValues[$opToken & Token::Type];
            $result = new BinaryExpression($operation, $result, self::parse($opToken & Token::Precedence, $expressionType));
            self::$assignable = false;
        }
        if (Precedence::Conditional->value < $minPrecedence) {
            return $result;
        }

        /**
         * parseConditionalExpression
         * https://tc39.github.io/ecma262/#prod-ConditionalExpression
         */
        if (self::consumeOpt(Token::Question)) {
            if (self::$currentToken === Token::Colon) {
                // Elvis `a ?: b`: evaluates $result once, returns it when truthy
                self::nextToken();
                $result = new ElvisExpression($result, self::parse(Precedence::Assign->value, $expressionType));
            } else {
                $yes = self::parse(Precedence::Assign->value, $expressionType);
                self::consume(Token::Colon);
                $result = new ConditionalExpression($result, $yes, self::parse(Precedence::Assign->value, $expressionType));
            }
            self::$assignable = false;
        }
        if (Precedence::Assign->value < $minPrecedence) {
            return $result;
        }

        /**
         * parseAssignmentExpression
         * https://tc39.github.io/ecma262/#prod-AssignmentExpression
         */
        switch (self::$currentToken) {
            case Token::Equals:
            case Token::PlusEquals:
            case Token::MinusEquals:
            case Token::AsteriskEquals:
            case Token::SlashEquals: {
                if (!self::$assignable) {
                    throw self::lhsNotAssignable();
                }
                /** @var string $op */
                $op = self::$tokenValues[self::$currentToken & Token::Type];
                self::nextToken();
                $result = new AssignExpression($result, self::parse(Precedence::Assign->value, $expressionType), $op);
                break;
            }
        }
        if (Precedence::Variadic->value < $minPrecedence) {
            return $result;
        }

        /**
         * parseValueConverter
         */
        while (self::consumeOpt(Token::Bar)) {
            if (self::$currentToken === Token::EOF) {
                throw self::expectedValueConverterIdentifier();
            }
            /** @var string $name */
            $name = self::$tokenValue;
            self::nextToken();
            $args = [];
            while (self::consumeOpt(Token::Colon)) {
                $args[] = self::parse(Precedence::Assign->value, $expressionType);
            }
            $result = new ValueConverterExpression($result, $name, $args);
        }

        /**
         * parseBindingBehavior
         */
        while (self::consumeOpt(Token::Ampersand)) {
            if (self::$currentToken === Token::EOF) {
                throw self::expectedBindingBehaviorIdentifier();
            }
            /** @var string $name */
            $name = self::$tokenValue;
            self::nextToken();
            $args = [];
            while (self::consumeOpt(Token::Colon)) {
                $args[] = self::parse(Precedence::Assign->value, $expressionType);
            }
            $result = new BindingBehaviorExpression($result, $name, $args);
        }

        if (self::$currentToken !== Token::EOF) {
            if ($expressionType === ExpressionType::Interpolation && self::$currentToken === Token::CloseBrace) {
                return $result;
            }
            if ($expressionType === ExpressionType::IsChainable && self::$currentToken === Token::Semicolon) {
                if (self::$index === self::$length) {
                    throw self::unconsumedToken();
                }
                self::$semicolonIndex = self::$index - 1;
                return $result;
            }
            if (self::tokenRaw() === 'of') {
                throw self::unexpectedOfKeyword();
            }
            throw self::unconsumedToken();
        }
        return $result;
    }

    /**
     * [key,]
     * [key]
     * [,value]
     * [key,value]
     */
    private static function parseArrayDestructuring(): DestructuringAssignmentExpression
    {
        /** @var list<DestructuringAssignmentSingleExpression> $items */
        $items = [];
        $target = null;
        $index = 0;
        while (true) {
            self::nextToken();
            switch (self::$currentToken) {
                case Token::CloseBracket:
                    if ($target !== null) {
                        $items[] = self::destructuringItem($target, $index);
                        $index++;
                        $target = null;
                    } else {
                        $index++;
                    }
                    break 2;
                case Token::Comma:
                    if ($target !== null) {
                        $items[] = self::destructuringItem($target, $index);
                        $index++;
                        $target = null;
                    } else {
                        $index++;
                    }
                    break;
                case Token::Identifier:
                    $target = self::tokenRaw();
                    break;
                default:
                    throw self::unexpectedTokenInDestructuring();
            }
        }
        self::consume(Token::CloseBracket);
        return new DestructuringAssignmentExpression(AstKind::ArrayDestructuring, $items, null, null);
    }

    private static function destructuringItem(string $target, int $index): DestructuringAssignmentSingleExpression
    {
        return new DestructuringAssignmentSingleExpression(
            new AccessMemberExpression(false, self::accessThis(0), $target),
            new AccessKeyedExpression(false, self::accessThis(0), new PrimitiveLiteralExpression($index)),
            null,
        );
    }

    /** @return list<Expression> */
    private static function parseArguments(): array
    {
        $optSave = self::$optional;

        self::nextToken();
        $args = [];
        while (self::$currentToken !== Token::CloseParen) {
            $args[] = self::parse(Precedence::Assign->value, ExpressionType::None);
            if (!self::consumeOpt(Token::Comma)) {
                break;
            }
        }
        self::consume(Token::CloseParen);

        self::$assignable = false;
        self::$optional = $optSave;

        return $args;
    }

    private static function parseKeyedExpression(Expression $result, bool $optional): Expression
    {
        $optSave = self::$optional;

        self::nextToken();
        $key = self::parse(Precedence::Assign->value, ExpressionType::None);
        $result = new AccessKeyedExpression(false, $result, $key, $optional);
        self::consume(Token::CloseBracket);

        self::$assignable = !$optSave;
        self::$optional = $optSave;

        return $result;
    }

    private static function parseOptionalChainLHS(Expression $lhs): Expression
    {
        self::$optional = true;
        self::$assignable = false;
        self::nextToken();
        if ((self::$currentToken & Token::OptionalSuffix) === 0) {
            throw self::unexpectedTokenInOptionalChain();
        }

        if ((self::$currentToken & Token::IdentifierName) !== 0) {
            return self::parseMemberExpressionLHS($lhs, true);
        }

        if (self::$currentToken === Token::OpenParen) {
            if ($lhs instanceof AccessScopeExpression) {
                return new CallScopeExpression($lhs->name, self::parseArguments(), $lhs->ancestor, true, $lhs->optionalAncestor);
            } elseif ($lhs instanceof AccessMemberExpression) {
                return new CallMemberExpression($lhs->object, $lhs->name, self::parseArguments(), $lhs->optional, true);
            } else {
                return new CallFunctionExpression($lhs, self::parseArguments(), true);
            }
        }

        if (self::$currentToken === Token::OpenBracket) {
            return self::parseKeyedExpression($lhs, true);
        }

        throw self::invalidTaggedTemplateOnOptionalChain();
    }

    private static function parseMemberExpressionLHS(Expression $lhs, bool $optional): Expression
    {
        /** @var string $rhs */
        $rhs = self::$tokenValue;
        switch (self::$currentToken) {
            case Token::QuestionDot:
                self::$optional = true;
                self::$assignable = false;

                $indexSave = self::$index;
                $startIndexSave = self::$startIndex;
                $currentTokenSave = self::$currentToken;
                $currentCharSave = self::$currentChar;
                $tokenValueSave = self::$tokenValue;
                $assignableSave = self::$assignable;
                $optionalSave = self::$optional;

                self::nextToken();
                if ((self::$currentToken & Token::OptionalSuffix) === 0) {
                    throw self::unexpectedTokenInOptionalChain();
                }

                if (self::$currentToken === Token::OpenParen) {
                    return new CallMemberExpression($lhs, $rhs, self::parseArguments(), $optional, true);
                }

                self::$index = $indexSave;
                self::$startIndex = $startIndexSave;
                self::$currentToken = $currentTokenSave;
                self::$currentChar = $currentCharSave;
                self::$tokenValue = $tokenValueSave;
                self::$assignable = $assignableSave;
                self::$optional = $optionalSave;

                return new AccessMemberExpression(false, $lhs, $rhs, $optional);
            case Token::OpenParen:
                self::$assignable = false;
                return new CallMemberExpression($lhs, $rhs, self::parseArguments(), $optional, false);
            default:
                self::$assignable = !self::$optional;
                self::nextToken();
                return new AccessMemberExpression(false, $lhs, $rhs, $optional);
        }
    }

    /**
     * https://tc39.es/ecma262/#prod-CoverParenthesizedExpressionAndArrowParameterList
     */
    private static function parseCoverParenthesizedExpressionAndArrowParameterList(ExpressionType $expressionType): Expression
    {
        self::nextToken();

        $indexSave = self::$index;
        $startIndexSave = self::$startIndex;
        $currentTokenSave = self::$currentToken;
        $currentCharSave = self::$currentChar;
        $tokenValueSave = self::$tokenValue;
        $optionalSave = self::$optional;

        /** @var list<BindingIdentifier> $arrowParams */
        $arrowParams = [];
        $paramsState = ArrowFnParams::Valid;
        $isParamList = false;

        while (true) {
            if (self::$currentToken === Token::DotDotDot) {
                self::nextToken();
                if (self::$currentToken !== Token::Identifier) {
                    throw self::expectedIdentifier();
                }
                $arrowParams[] = new BindingIdentifier((string) self::$tokenValue);

                self::nextToken();
                if (self::$currentToken === Token::Comma) {
                    throw self::restParamsMustBeLastParam();
                }

                if (self::$currentToken !== Token::CloseParen) {
                    throw self::invalidSpreadOp();
                }

                self::nextToken();
                if (self::$currentToken !== Token::Arrow) {
                    throw self::invalidSpreadOp();
                }

                self::nextToken();
                $optSave = self::$optional;
                $depthSave = self::$scopeDepth;
                ++self::$scopeDepth;
                $body = self::parse(Precedence::Assign->value, ExpressionType::None);
                self::$optional = $optSave;
                self::$scopeDepth = $depthSave;
                self::$assignable = false;
                return new ArrowFunction($arrowParams, $body, true);
            }

            switch (self::$currentToken) {
                case Token::Identifier:
                    $arrowParams[] = new BindingIdentifier((string) self::$tokenValue);
                    self::nextToken();
                    break;
                case Token::CloseParen:
                    // ()     - only valid if followed directly by an arrow
                    self::nextToken();
                    break 2;
                case Token::OpenBrace:
                    // ({     - may be a valid parenthesized expression
                case Token::OpenBracket:
                    // ([     - may be a valid parenthesized expression
                    self::nextToken();
                    $paramsState = ArrowFnParams::Destructuring;
                    break;
                case Token::Comma:
                    // (,     - never valid
                    // (a,,   - never valid
                    $paramsState = ArrowFnParams::Invalid;
                    $isParamList = true;
                    break 2;
                case Token::OpenParen:
                    // ((     - may be a valid nested parenthesized expression or arrow fn
                    // (a,(   - never valid
                    $paramsState = ArrowFnParams::Invalid;
                    break 2;
                default:
                    self::nextToken();
                    $paramsState = ArrowFnParams::Invalid;
                    break;
            }

            switch (self::$currentToken) {
                case Token::Comma:
                    self::nextToken();
                    $isParamList = true;
                    if ($paramsState === ArrowFnParams::Valid) {
                        break;
                    }
                    // ([something invalid],   - treat as arrow fn / invalid arrow params
                    break 2;
                case Token::CloseParen:
                    self::nextToken();
                    break 2;
                case Token::Equals:
                    // (a=a     - may be a valid parenthesized expression
                    if ($paramsState === ArrowFnParams::Valid) {
                        $paramsState = ArrowFnParams::Default;
                    }
                    break 2;
                case Token::Arrow:
                    // (a,a=>  - never valid
                    if ($isParamList) {
                        throw self::invalidArrowParameterList();
                    }
                    // (a=>    - may be a valid parenthesized expression with nested arrow fn
                    self::nextToken();
                    $paramsState = ArrowFnParams::Invalid;
                    break 2;
                default:
                    if ($paramsState === ArrowFnParams::Valid) {
                        $paramsState = ArrowFnParams::Invalid;
                    }
                    break 2;
            }
        }

        if (self::$currentToken === Token::Arrow) {
            if ($paramsState === ArrowFnParams::Valid) {
                self::nextToken();
                if (self::$currentToken === Token::OpenBrace) {
                    throw self::functionBodyInArrowFn();
                }
                $optSave = self::$optional;
                $depthSave = self::$scopeDepth;
                ++self::$scopeDepth;
                $body = self::parse(Precedence::Assign->value, ExpressionType::None);
                self::$optional = $optSave;
                self::$scopeDepth = $depthSave;
                self::$assignable = false;
                return new ArrowFunction($arrowParams, $body);
            }
            throw self::invalidArrowParameterList();
        } elseif ($paramsState === ArrowFnParams::Valid && $arrowParams === []) {
            // ()    - never valid as a standalone expression
            throw self::missingExpectedToken(Token::Arrow);
        }

        if ($isParamList) {
            // ([something invalid],   - treat as arrow fn / invalid arrow params
            switch ($paramsState) {
                case ArrowFnParams::Invalid:
                    throw self::invalidArrowParameterList();
                case ArrowFnParams::Default:
                    throw self::defaultParamsInArrowFn();
                case ArrowFnParams::Destructuring:
                    throw self::destructuringParamsInArrowFn();
                case ArrowFnParams::Valid:
                    break;
            }
        }

        self::$index = $indexSave;
        self::$startIndex = $startIndexSave;
        self::$currentToken = $currentTokenSave;
        self::$currentChar = $currentCharSave;
        self::$tokenValue = $tokenValueSave;
        self::$optional = $optionalSave;

        $optSave = self::$optional;
        $expr = self::parse(Precedence::Assign->value, $expressionType);
        self::$optional = $optSave;
        self::consume(Token::CloseParen);

        if (self::$currentToken === Token::Arrow) {
            // we only get here if there was a valid parenthesized expression which was not valid as arrow fn params
            switch ($paramsState) {
                case ArrowFnParams::Invalid:
                    throw self::invalidArrowParameterList();
                case ArrowFnParams::Default:
                    throw self::defaultParamsInArrowFn();
                case ArrowFnParams::Destructuring:
                    throw self::destructuringParamsInArrowFn();
                case ArrowFnParams::Valid:
                    break;
            }
        }

        return $expr;
    }

    /**
     * parseArrayLiteralExpression
     * https://tc39.github.io/ecma262/#prod-ArrayLiteralExpression
     */
    private static function parseArrayLiteralExpression(ExpressionType $expressionType): ArrayLiteralExpression
    {
        $optSave = self::$optional;

        self::nextToken();
        $elements = [];
        while (self::$currentToken !== Token::CloseBracket) {
            if (self::consumeOpt(Token::Comma)) {
                $elements[] = self::$undefined;
                continue;
            }
            $elements[] = self::parse(Precedence::Assign->value, $expressionType);
            if (!self::consumeOpt(Token::Comma)) {
                break;
            }
        }

        self::$optional = $optSave;

        self::consume(Token::CloseBracket);
        self::$assignable = false;
        return new ArrayLiteralExpression($elements);
    }

    /**
     * Repeat scope lookup gives override-context and Object.prototype properties
     * precedence over binding-context locals. Keep those names out of newly
     * projected object-pattern locals instead of changing scope lookup globally.
     * @var list<string>
     */
    private const RESERVED_OBJECT_BINDING_PATTERN_LOCAL_NAMES = [
        'constructor', 'hasOwnProperty', 'isPrototypeOf', 'propertyIsEnumerable',
        'toLocaleString', 'toString', 'valueOf', '__defineGetter__', '__defineSetter__',
        '__lookupGetter__', '__lookupSetter__', '__proto__',
        '$index', '$length', '$odd', '$even', '$first', '$middle', '$last', '$previous',
        '$item', '__items__',
    ];

    private static function parseForOfStatement(Expression $result): ForOfStatement
    {
        if ($result instanceof ObjectBindingPattern) {
            $localNames = [];
            foreach ($result->values as $value) {
                if (
                    !$value instanceof AccessScopeExpression
                    || $value->ancestor !== 0
                    || isset($localNames[$value->name])
                    || in_array($value->name, self::RESERVED_OBJECT_BINDING_PATTERN_LOCAL_NAMES, true)
                ) {
                    throw self::unsupportedObjectBindingPattern();
                }
                $localNames[$value->name] = true;
            }
        }
        if (
            !$result instanceof ObjectBindingPattern
            && !$result instanceof BindingIdentifier
            && !($result instanceof DestructuringAssignmentExpression)
        ) {
            throw self::invalidLHSBindingIdentifierInForOf($result->kind->value);
        }
        if (self::$currentToken !== Token::OfKeyword) {
            throw self::invalidLHSBindingIdentifierInForOf($result->kind->value);
        }
        self::nextToken();
        $declaration = $result;
        $statement = self::parse(Precedence::Variadic->value, ExpressionType::IsChainable);
        return new ForOfStatement($declaration, $statement, self::$semicolonIndex);
    }

    /**
     * parseObjectLiteralExpression
     * https://tc39.github.io/ecma262/#prod-Literal
     */
    private static function parseObjectLiteralExpression(ExpressionType $expressionType): ObjectBindingPattern|ObjectLiteralExpression
    {
        $optSave = self::$optional;

        $keys = [];
        $values = [];
        self::nextToken();
        while (self::$currentToken !== Token::CloseBrace) {
            $keys[] = (string) self::$tokenValue;
            // Literal = mandatory colon
            if ((self::$currentToken & Token::StringOrNumericLiteral) !== 0) {
                self::nextToken();
                self::consume(Token::Colon);
                $values[] = self::parse(Precedence::Assign->value, $expressionType === ExpressionType::IsIterator ? ExpressionType::None : $expressionType);
            } elseif ((self::$currentToken & Token::IdentifierName) !== 0) {
                // IdentifierName = optional colon
                $currentChar = self::$currentChar;
                $currentToken = self::$currentToken;
                $index = self::$index;
                self::nextToken();
                if (self::consumeOpt(Token::Colon)) {
                    $values[] = self::parse(Precedence::Assign->value, $expressionType === ExpressionType::IsIterator ? ExpressionType::None : $expressionType);
                } else {
                    // Shorthand
                    self::$currentChar = $currentChar;
                    self::$currentToken = $currentToken;
                    self::$index = $index;
                    $values[] = self::parse(Precedence::Primary->value, $expressionType === ExpressionType::IsIterator ? ExpressionType::None : $expressionType);
                }
            } else {
                throw self::invalidPropDefInObjLiteral();
            }
            if (self::$currentToken !== Token::CloseBrace) {
                self::consume(Token::Comma);
            }
        }

        self::$optional = $optSave;

        self::consume(Token::CloseBrace);
        if ($expressionType === ExpressionType::IsIterator) {
            return new ObjectBindingPattern($keys, $values);
        } else {
            self::$assignable = false;
            return new ObjectLiteralExpression($keys, $values);
        }
    }

    private static function parseInterpolation(): ?Interpolation
    {
        $parts = [];
        /** @var list<Expression> $expressions */
        $expressions = [];
        $length = self::$length;
        $result = '';
        while (self::$index < $length) {
            switch (self::$currentChar) {
                case Char::Dollar:
                    if (self::charCodeAt(self::$index + 1) === Char::OpenBrace) {
                        $parts[] = $result;
                        $result = '';

                        self::$index += 2;
                        self::$currentChar = self::charCodeAt(self::$index);
                        $exprStart = self::$index;
                        self::nextToken();
                        $expr = self::parse(Precedence::Variadic->value, ExpressionType::Interpolation);
                        // slice the raw "${...}" body for error messages;
                        // the scan position sits past the closing '}'
                        $src = rtrim(mb_substr(self::$input, $exprStart, self::$index - $exprStart));
                        $expr->sourceText = trim(str_ends_with($src, '}') ? substr($src, 0, -1) : $src);
                        $expressions[] = $expr;
                        continue 2;
                    } else {
                        $result .= '$';
                    }
                    break;
                case Char::Backslash:
                    $result .= Char::chr(Char::unescapeCode(self::nextChar()));
                    break;
                default:
                    $result .= Char::chr(self::$currentChar);
            }
            self::nextChar();
        }
        if (count($expressions) > 0) {
            $parts[] = $result;
            return new Interpolation($parts, $expressions);
        }
        return null;
    }

    /**
     * parseTemplateLiteralExpression
     * https://tc39.github.io/ecma262/#prod-Literal
     */
    private static function parseTemplate(ExpressionType $expressionType, ?Expression $result, bool $tagged): Expression
    {
        $optSave = self::$optional;

        $cooked = [(string) self::$tokenValue];
        self::consume(Token::TemplateContinuation);
        $expressions = [self::parse(Precedence::Assign->value, $expressionType)];
        while ((self::$currentToken = self::scanTemplateTail()) !== Token::TemplateTail) {
            $cooked[] = (string) self::$tokenValue;
            self::consume(Token::TemplateContinuation);
            $expressions[] = self::parse(Precedence::Assign->value, $expressionType);
        }
        $cooked[] = (string) self::$tokenValue;

        self::$assignable = false;
        self::$optional = $optSave;
        self::nextToken();
        if ($tagged) {
            assert($result !== null);
            return new TaggedTemplateExpression($cooked, $cooked, $result, $expressions);
        }
        return new TemplateExpression($cooked, $expressions);
    }

    private static function createTemplateTail(Expression $result): TaggedTemplateExpression
    {
        self::$assignable = false;
        $strings = [(string) self::$tokenValue];
        self::nextToken();
        return new TaggedTemplateExpression($strings, $strings, $result, []);
    }

    private static function nextToken(): void
    {
        while (self::$index < self::$length) {
            self::$startIndex = self::$index;
            $scanner = self::$charScanners[self::$currentChar] ?? null;
            $token = $scanner !== null ? $scanner() : throw self::unexpectedCharacter();
            if ($token !== null) {
                self::$currentToken = $token;
                return;
            }
        }
        self::$currentToken = Token::EOF;
    }

    private static function nextChar(): int
    {
        return self::$currentChar = self::charCodeAt(++self::$index);
    }

    private static function scanIdentifier(): int
    {
        // run to the next non-idPart
        while ((self::$idParts[self::nextChar()] ?? 0) !== 0) {
        }

        self::$tokenValue = self::tokenRaw();
        return self::$keywordLookup[self::$tokenValue] ?? Token::Identifier;
    }

    private static function scanNumber(bool $isFloat): int
    {
        $char = self::$currentChar;
        if (!$isFloat) {
            do {
                $char = self::nextChar();
            } while ($char <= Char::Nine && $char >= Char::Zero);

            if ($char !== Char::Dot) {
                self::$tokenValue = intval(self::tokenRaw());
                return Token::NumericLiteral;
            }
            // past this point it's always a float
            $char = self::nextChar();
            if (self::$index >= self::$length) {
                // unless the number ends with a dot - that behaves a little different in native ES expressions
                // but in our AST that behavior has no effect because numbers are always stored in variables
                self::$tokenValue = intval(mb_substr(self::tokenRaw(), 0, -1));
                return Token::NumericLiteral;
            }
        }

        if ($char <= Char::Nine && $char >= Char::Zero) {
            do {
                $char = self::nextChar();
            } while ($char <= Char::Nine && $char >= Char::Zero);
        } else {
            self::$currentChar = self::charCodeAt(--self::$index);
        }

        self::$tokenValue = floatval(self::tokenRaw());
        return Token::NumericLiteral;
    }

    private static function scanString(): int
    {
        $quote = self::$currentChar;
        self::nextChar(); // Skip initial quote.

        $buffer = [];
        $marker = self::$index;

        while (self::$currentChar !== $quote) {
            if (self::$currentChar === Char::Backslash) {
                $buffer[] = mb_substr(self::$input, $marker, self::$index - $marker);
                self::nextChar();
                $unescaped = Char::unescapeCode(self::$currentChar);
                self::nextChar();
                $buffer[] = Char::chr($unescaped);
                $marker = self::$index;
            } elseif (self::$index >= self::$length) {
                throw self::unterminatedStringLiteral();
            } else {
                self::nextChar();
            }
        }

        $buffer[] = mb_substr(self::$input, $marker, self::$index - $marker);
        self::nextChar(); // Skip terminating quote.

        self::$tokenValue = implode('', $buffer);
        return Token::StringLiteral;
    }

    private static function scanTemplate(): int
    {
        $tail = true;
        $result = '';

        while (self::nextChar() !== Char::Backtick) {
            if (self::$currentChar === Char::Dollar) {
                if ((self::$index + 1) < self::$length && self::charCodeAt(self::$index + 1) === Char::OpenBrace) {
                    self::$index++;
                    $tail = false;
                    break;
                } else {
                    $result .= '$';
                }
            } elseif (self::$currentChar === Char::Backslash) {
                $result .= Char::chr(Char::unescapeCode(self::nextChar()));
            } else {
                if (self::$index >= self::$length) {
                    throw self::unterminatedTemplateLiteral();
                }
                $result .= Char::chr(self::$currentChar);
            }
        }

        self::nextChar();
        self::$tokenValue = $result;
        if ($tail) {
            return Token::TemplateTail;
        }
        return Token::TemplateContinuation;
    }

    private static function scanTemplateTail(): int
    {
        if (self::$index >= self::$length) {
            throw self::unterminatedTemplateLiteral();
        }
        self::$index--;
        return self::scanTemplate();
    }

    private static function consumeOpt(int $token): bool
    {
        if (self::$currentToken === $token) {
            self::nextToken();
            return true;
        }

        return false;
    }

    private static function consume(int $token): void
    {
        if (self::$currentToken === $token) {
            self::nextToken();
        } else {
            throw self::missingExpectedToken($token);
        }
    }

    // #region errors

    private static function invalidStartOfExpression(): ParserException
    {
        return ParserException::create(ParseError::InvalidStart, self::$input);
    }

    private static function invalidSpreadOp(): ParserException
    {
        return ParserException::create(ParseError::NoSpread, self::$input);
    }

    private static function expectedIdentifier(): ParserException
    {
        return ParserException::create(ParseError::ExpectedIdentifier, self::$input);
    }

    private static function invalidMemberExpression(): ParserException
    {
        return ParserException::create(ParseError::InvalidMemberExpr, self::$input);
    }

    private static function unexpectedEndOfExpression(): ParserException
    {
        return ParserException::create(ParseError::UnexpectedEnd, self::$input);
    }

    private static function unconsumedToken(): ParserException
    {
        return ParserException::create(ParseError::UnconsumedToken, self::tokenRaw(), self::$index, self::$input);
    }

    private static function lhsNotAssignable(): ParserException
    {
        return ParserException::create(ParseError::LhsNotAssignable, self::$input);
    }

    private static function expectedValueConverterIdentifier(): ParserException
    {
        return ParserException::create(ParseError::ExpectedConverterIdentifier, self::$input);
    }

    private static function expectedBindingBehaviorIdentifier(): ParserException
    {
        return ParserException::create(ParseError::ExpectedBehaviorIdentifier, self::$input);
    }

    private static function unexpectedOfKeyword(): ParserException
    {
        return ParserException::create(ParseError::UnexpectedKeywordOf, self::$input);
    }

    private static function unexpectedImportKeyword(): ParserException
    {
        return ParserException::create(ParseError::UnexpectedKeywordImport, self::$input);
    }

    private static function invalidLHSBindingIdentifierInForOf(mixed $kind): ParserException
    {
        return ParserException::create(ParseError::InvalidIdentifierInForOf, self::$input, $kind);
    }

    private static function invalidPropDefInObjLiteral(): ParserException
    {
        return ParserException::create(ParseError::InvalidIdentifierObjectLiteralKey, self::$input);
    }

    private static function unterminatedStringLiteral(): ParserException
    {
        return ParserException::create(ParseError::UnterminatedString, self::$input);
    }

    private static function unterminatedTemplateLiteral(): ParserException
    {
        return ParserException::create(ParseError::UnterminatedTemplateString, self::$input);
    }

    private static function missingExpectedToken(int $token): ParserException
    {
        return ParserException::create(ParseError::MissingExpectedToken, self::$tokenValues[$token & Token::Type], self::$input);
    }

    private static function unexpectedTokenInDestructuring(): ParserException
    {
        return ParserException::create(ParseError::UnexpectedTokenDestructuring, self::tokenRaw(), self::$index, self::$input);
    }

    private static function unexpectedTokenInOptionalChain(): ParserException
    {
        return ParserException::create(ParseError::UnexpectedTokenOptionalChain, self::tokenRaw(), self::$index - 1, self::$input);
    }

    private static function invalidTaggedTemplateOnOptionalChain(): ParserException
    {
        return ParserException::create(ParseError::InvalidTagInOptionalChain, self::$input);
    }

    private static function invalidArrowParameterList(): ParserException
    {
        return ParserException::create(ParseError::InvalidArrowParams, self::$input);
    }

    private static function defaultParamsInArrowFn(): ParserException
    {
        return ParserException::create(ParseError::NoArrowParamDefaultValue, self::$input);
    }

    private static function destructuringParamsInArrowFn(): ParserException
    {
        return ParserException::create(ParseError::NoArrowParamDestructuring, self::$input);
    }

    private static function restParamsMustBeLastParam(): ParserException
    {
        return ParserException::create(ParseError::RestMustBeLast, self::$input);
    }

    private static function unsupportedObjectBindingPattern(): ParserException
    {
        return ParserException::create(ParseError::UnsupportedObjectBindingPattern, self::$input);
    }

    private static function functionBodyInArrowFn(): ParserException
    {
        return ParserException::create(ParseError::NoArrowFnBody, self::$input);
    }

    private static function unexpectedDoubleDot(): ParserException
    {
        return ParserException::create(ParseError::UnexpectedDoubleDot, self::$index - 1, self::$input);
    }

    private static function unexpectedCharacter(): ParserException
    {
        return ParserException::create(ParseError::UnexpectedCharacter, self::$input);
    }

    // #endregion
}
