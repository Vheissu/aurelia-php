<?php

declare(strict_types=1);

namespace Aurelia\Validation;

/**
 * Default message registry for rule aliases — the PHP counterpart of TS's
 * `ValidationRuleAliasMessage` metadata. Defaults are keyed by rule class;
 * per-instance overrides (e.g. group/state rules) live in a WeakMap.
 */
final class ValidationRuleAliasMessage
{
    /** @var array<class-string, array<string, string>> */
    /** @var array<string, array<string, string>> */
    private static array $classDefaults = [];

    /** @var \WeakMap<BaseValidationRule, array<string, string>> */
    private static \WeakMap $instanceDefaults;

    /** @return \WeakMap<BaseValidationRule, array<string, string>> */
    private static function instanceMap(): \WeakMap
    {
        return self::$instanceDefaults ??= new \WeakMap();
    }

    /**
     * @param array<string, string> $aliases messageKey => defaultMessage
     */
    public static function define(string $ruleClass, array $aliases): void
    {
        self::$classDefaults[$ruleClass] = $aliases;
    }

    /**
     * @param array<string, string> $aliases
     */
    public static function setInstanceDefaults(BaseValidationRule $rule, array $aliases, bool $append): void
    {
        $existing = self::instanceMap()[$rule] ?? [];
        self::instanceMap()[$rule] = $append ? $existing + $aliases : $aliases;
    }

    /**
     * @return array<string, string> messageKey => defaultMessage
     */
    public static function getDefaultMessages(BaseValidationRule $rule): array
    {
        $instance = self::instanceMap()[$rule] ?? null;
        if ($instance !== null) {
            return $instance;
        }
        return self::$classDefaults[$rule::class] ?? self::$classDefaults[BaseValidationRule::class] ?? [];
    }
}

ValidationRuleAliasMessage::define(EqualsRule::class, [
    'equals' => '${$displayName} must be ${$rule.expectedValue}.',
]);
ValidationRuleAliasMessage::define(RangeRule::class, [
    'min' => '${$displayName} must be at least ${$rule.min}.',
    'max' => '${$displayName} must be at most ${$rule.max}.',
    'range' => '${$displayName} must be between or equal to ${$rule.min} and ${$rule.max}.',
    'between' => '${$displayName} must be between but not equal to ${$rule.min} and ${$rule.max}.',
]);
ValidationRuleAliasMessage::define(SizeRule::class, [
    'minItems' => '${$displayName} must contain at least ${$rule.count} item${$rule.count === 1 ? \'\' : \'s\'}.',
    'maxItems' => '${$displayName} cannot contain more than ${$rule.count} item${$rule.count === 1 ? \'\' : \'s\'}.',
]);
ValidationRuleAliasMessage::define(LengthRule::class, [
    'minLength' => '${$displayName} must be at least ${$rule.length} character${$rule.length === 1 ? \'\' : \'s\'}.',
    'maxLength' => '${$displayName} cannot be longer than ${$rule.length} character${$rule.length === 1 ? \'\' : \'s\'}.',
]);
ValidationRuleAliasMessage::define(RegexRule::class, [
    'matches' => '${$displayName} is not correctly formatted.',
    'email' => '${$displayName} is not a valid email.',
]);
ValidationRuleAliasMessage::define(RequiredRule::class, [
    'required' => '${$displayName} is required.',
]);
ValidationRuleAliasMessage::define(BaseValidationRule::class, [
    '' => '${$displayName} is invalid.',
]);
