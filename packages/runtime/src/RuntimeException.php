<?php

declare(strict_types=1);

namespace Aurelia\Runtime;

/**
 * An Aurelia-coded runtime error. Message format matches the TS dev build:
 * "AUR0114: Ast eval error: cannot access property "x" of null."
 */
final class RuntimeException extends \RuntimeException
{
    private const MESSAGES = [
        RuntimeError::MethodNotImplemented->value => 'Method {{0}} not implemented',

        RuntimeError::AstBehaviorNotFound->value => 'Ast eval error: binding behavior "{{0}}" could not be found. Did you forget to register it as a dependency?',
        RuntimeError::AstBehaviorDuplicated->value => 'Ast eval error: binding behavior "{{0}}" already applied.',
        RuntimeError::AstConverterNotFound->value => 'Ast eval error: value converter "{{0}}" could not be found. Did you forget to register it as a dependency?',
        RuntimeError::AstHostNotFound->value => 'Ast eval error: unable to find $host context. Did you forget [au-slot] attribute?',
        RuntimeError::AstNoAssignHost->value => 'Ast eval error: invalid assignment. "$host" is a reserved keyword.',
        RuntimeError::AstNotAFunction->value => 'Ast eval error: expression is not a function.',
        RuntimeError::AstUnknownUnaryOperator->value => 'Ast eval error: unknown unary operator: "{{0}}"',
        RuntimeError::AstUnknownBinaryOperator->value => 'Ast eval error: unknown binary operator: "{{0}}"',
        RuntimeError::AstTaggedNotAFunction->value => 'Ast eval error: left-hand side of tagged template expression is not a function.',
        RuntimeError::AstNameIsNotAFunction->value => 'Ast eval error: expected "{{0}}" to be a function',
        RuntimeError::AstDestructNull->value => 'Ast eval error: cannot use non-object value for destructuring assignment.',
        RuntimeError::AstIncrementInfiniteLoop->value => 'Ast eval error: infinite loop detected. Increment operators should only be used in event handlers.',
        RuntimeError::AstNullishMemberAccess->value => 'Ast eval error: cannot access property "{{0}}" of {{1}}.',
        RuntimeError::AstNullishKeyedAccess->value => 'Ast eval error: cannot access key "{{0}}" of {{1}}.',
        RuntimeError::AstNullishAssignment->value => 'Ast eval error: cannot assign value to property "{{0}}" of null/undefined.',
        RuntimeError::AstTrackDecoratorNotAMethod->value => 'The @astTrack decorator can only be applied to methods, "{{0}}" is not a method.',
        RuntimeError::AstNonPublicMemberAccess->value => 'Ast eval error: member "{{1}}" of class "{{0}}" is not publicly accessible; templates can only reach public members.',
        RuntimeError::AstNotStringable->value => 'Ast eval error: cannot render {{0}} as text in "{{1}}"; {{2}}.',
        RuntimeError::AstInvalidOperandTypes->value => 'Ast eval error: operator "{{0}}" cannot be applied to {{1}} and {{2}}.',
        RuntimeError::AstScalarHasNoMethods->value => 'Ast eval error: {{0}} values have no methods; "{{1}}" cannot be called — use a value converter instead (e.g. | upper, | map, | count).',
        RuntimeError::AstLengthNotSupported->value => 'Ast eval error: ".length" is not a member of {{0}} values; use the | count value converter (e.g. ${x | count}).',

        RuntimeError::NullScope->value => 'Trying to retrieve a property or build a scope from a null/undefined scope',
        RuntimeError::CreateScopeWithNullContext->value => 'Trying to create a scope with null/undefined binding context',
    ];

    public function __construct(
        public readonly RuntimeError $errorCode,
        string $message,
    ) {
        parent::__construct(sprintf('AUR%04d: %s', $errorCode->value, $message), $errorCode->value);
    }

    public static function create(RuntimeError $code, mixed ...$details): self
    {
        $message = self::MESSAGES[$code->value];
        foreach ($details as $i => $detail) {
            $message = str_replace('{{' . $i . '}}', self::detail($detail), $message);
        }
        return new self($code, $message);
    }

    private static function detail(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value), is_bool($value) => var_export($value, true),
            $value === null => 'null',
            $value instanceof \Stringable => (string) $value,
            is_object($value) => $value::class,
            is_array($value) => implode(',', array_map(self::detail(...), $value)),
            default => get_debug_type($value),
        };
    }
}
