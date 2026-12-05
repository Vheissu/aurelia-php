<?php

declare(strict_types=1);

namespace Aurelia\ExpressionParser;

/**
 * An Aurelia-coded parse error. Message format matches the TS dev build:
 * "AUR0151: Expression error: invalid start: "...""
 */
final class ParserException extends \RuntimeException
{
    private const MESSAGES = [
        ParseError::MethodNotImplemented->value => 'Method {{0}} not implemented',

        ParseError::AstBehaviorNotFound->value => 'Ast eval error: binding behavior "{{0}}" could not be found. Did you forget to register it as a dependency?',
        ParseError::AstBehaviorDuplicated->value => 'Ast eval error: binding behavior "{{0}}" already applied.',
        ParseError::AstConverterNotFound->value => 'Ast eval error: value converter "{{0}}" could not be found. Did you forget to register it as a dependency?',
        ParseError::AstHostNotFound->value => 'Ast eval error: unable to find $host context. Did you forget [au-slot] attribute?',
        ParseError::AstNoAssignHost->value => 'Ast eval error: invalid assignment. "$host" is a reserved keyword.',
        ParseError::AstNotAFunction->value => 'Ast eval error: expression is not a function.',
        ParseError::AstUnknownUnaryOperator->value => 'Ast eval error: unknown unary operator: "{{0}}"',
        ParseError::AstUnknownBinaryOperator->value => 'Ast eval error: unknown binary operator: "{{0}}"',
        ParseError::AstTaggedNotAFunction->value => 'Ast eval error: left-hand side of tagged template expression is not a function.',
        ParseError::AstNameIsNotAFunction->value => 'Ast eval error: expected "{{0}}" to be a function',
        ParseError::AstDestructNull->value => 'Ast eval error: cannot use non-object value for destructuring assignment.',

        ParseError::InvalidStart->value => 'Expression error: invalid start: "{{0}}"',
        ParseError::NoSpread->value => 'Expression error: spread operator is not supported: "{{0}}"',
        ParseError::ExpectedIdentifier->value => 'Expression error: expected identifier: "{{0}}"',
        ParseError::InvalidMemberExpr->value => 'Expression error: invalid member expression: "{{0}}"',
        ParseError::UnexpectedEnd->value => 'Expression error: unexpected end of expression: "{{0}}"',
        ParseError::UnconsumedToken->value => 'Expression error: unconsumed token: "{{0}}" at position {{1}} of "{{2}}"',
        ParseError::InvalidEmpty->value => 'Expression error: invalid empty expression. Empty expression is only valid in event bindings (trigger, delegate, capture etc...)',
        ParseError::LhsNotAssignable->value => 'Expression error: left hand side of expression is not assignable: "{{0}}"',
        ParseError::ExpectedConverterIdentifier->value => 'Expression error: expected identifier to come after value converter operator: "{{0}}"',
        ParseError::ExpectedBehaviorIdentifier->value => 'Expression error: expected identifier to come after binding behavior operator: {{0}}',
        ParseError::UnexpectedKeywordOf->value => 'Expression error: unexpected keyword "of": "{{0}}"',
        ParseError::UnexpectedKeywordImport->value => 'Expression error: unexpected keyword "import": "{{0}}"',
        ParseError::InvalidIdentifierInForOf->value => 'Expression error: invalid BindingIdentifier at left hand side of "of": "{{0}}" | kind: {{1}}',
        ParseError::InvalidIdentifierObjectLiteralKey->value => 'Expression error: invalid or unsupported property definition in object literal: "{{0}}"',
        ParseError::UnterminatedString->value => 'Expression error: unterminated quote in string literal: "{{0}}"',
        ParseError::UnterminatedTemplateString->value => 'Expression error: unterminated template string: "{{0}}"',
        ParseError::MissingExpectedToken->value => 'Expression error: missing expected token "{{0}}" in "{{1}}"',
        ParseError::UnexpectedCharacter->value => 'Expression error: unexpected character: "{{0}}"',
        ParseError::UnexpectedTokenDestructuring->value => 'Expression error: unexpected "{{0}}" at position "{{1}}" for destructuring assignment in "{{2}}"',
        ParseError::UnexpectedTokenOptionalChain->value => 'Expression error: unexpected {{0}} at position "{{1}}" for optional chain in "{{2}}"',
        ParseError::InvalidTagInOptionalChain->value => 'Expression error: invalid tagged template on optional chain in "{{1}}"',
        ParseError::InvalidArrowParams->value => 'Expression error: invalid arrow parameter list in "{{0}}"',
        ParseError::NoArrowParamDefaultValue->value => 'Expression error: arrow function with default parameters is not supported: "{{0}}"',
        ParseError::NoArrowParamDestructuring->value => 'Expression error: arrow function with destructuring parameters is not supported: "{{0}}"',
        ParseError::RestMustBeLast->value => 'Expression error: rest parameter must be last formal parameter in arrow function: "{{0}}"',
        ParseError::UnsupportedObjectBindingPattern->value => 'Expression error: object binding patterns only support identifiers and aliases with unique, non-reserved local names: "{{0}}"',
        ParseError::NoArrowFnBody->value => 'Expression error: arrow function with function body is not supported: "{{0}}"',
        ParseError::UnexpectedDoubleDot->value => 'Expression error: unexpected token \'.\' at position "{{1}}" in "{{0}}"',
        ParseError::NewKeywordNotSupported->value => 'Expression error: "new" is not supported in template expressions; there are no instantiable globals: "{{0}}"',
        ParseError::VoidKeywordNotSupported->value => 'Expression error: "void" is not supported in template expressions: "{{0}}"',
    ];

    public function __construct(
        public readonly ParseError $errorCode,
        string $message,
    ) {
        parent::__construct(sprintf('AUR%04d: %s', $errorCode->value, $message), $errorCode->value);
    }

    public static function create(ParseError $code, mixed ...$details): self
    {
        $message = self::MESSAGES[$code->value];
        foreach ($details as $i => $detail) {
            $message = str_replace('{{' . $i . '}}', self::stringify($detail), $message);
        }
        return new self($code, $message);
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value), is_bool($value) => var_export($value, true),
            $value === null => 'null',
            $value instanceof \Stringable => (string) $value,
            is_object($value) => $value::class,
            is_array($value) => implode(',', array_map(self::stringify(...), $value)),
            default => get_debug_type($value),
        };
    }
}
