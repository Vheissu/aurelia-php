<?php

declare(strict_types=1);

namespace Aurelia\Validation;

use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\ExpressionParser\Ast\Interpolation;
use Aurelia\ExpressionParser\Ast\PrimitiveLiteralExpression;
use Aurelia\ExpressionParser\AstKind;
use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\ExpressionType;

/**
 * Retrieves validation messages and property display names. Replaceable —
 * the i18n package can register a localized implementation.
 */
class ValidationMessageProvider
{
    /** @var \WeakMap<BaseValidationRule, array<string, Expression>> */
    protected \WeakMap $registeredMessages;

    public function __construct(
        public readonly ExpressionParser $parser = new ExpressionParser(),
    ) {
        $this->registeredMessages = new \WeakMap();
    }

    public function getMessage(BaseValidationRule $rule): Expression
    {
        $messageKey = $rule->getMessageKey();
        $lookup = $this->registeredMessages[$rule] ?? null;
        if ($lookup !== null) {
            $parsed = $lookup['__explicit'] ?? (isset($messageKey) ? ($lookup[$messageKey] ?? null) : null);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        $messages = ValidationRuleAliasMessage::getDefaultMessages($rule);
        $message = null;
        if (count($messages) === 1 && $messageKey === null) {
            $message = reset($messages);
        } elseif ($messageKey !== null && isset($messages[$messageKey])) {
            $message = $messages[$messageKey];
        }
        if ($message === null) {
            $message = ValidationRuleAliasMessage::getDefaultMessages(new class extends BaseValidationRule {
            })[''] ?? '${$displayName} is invalid.';
        }
        return $this->setMessage($rule, $message);
    }

    public function setMessage(BaseValidationRule $rule, string $message, bool $explicit = false): Expression
    {
        $parsed = $this->parseMessage($message);
        $lookup = $this->registeredMessages[$rule] ?? [];
        $lookup[$explicit ? '__explicit' : ($rule->getMessageKey() ?? '')] = $parsed;
        $this->registeredMessages[$rule] = $lookup;
        return $parsed;
    }

    public function parseMessage(string $message): Expression
    {
        $parsed = $this->parser->parse($message, ExpressionType::Interpolation);
        if ($parsed instanceof Interpolation) {
            foreach ($parsed->expressions as $expr) {
                if ($expr->kind === AstKind::AccessScope || $expr->kind === AstKind::AccessThis) {
                    /** @var \Aurelia\ExpressionParser\Ast\AccessScopeExpression|\Aurelia\ExpressionParser\Ast\AccessThisExpression $expr */
                    if ($expr->ancestor > 0 || $expr->kind === AstKind::AccessThis) {
                        throw ValidationException::create(ValidationError::ParentInMessage);
                    }
                }
            }
            return $parsed;
        }
        return new PrimitiveLiteralExpression($message);
    }

    public function getDisplayName(string|int|null $propertyName, string|\Closure|null $displayName = null): ?string
    {
        if ($displayName !== null) {
            return $displayName instanceof \Closure ? $displayName() : $displayName;
        }
        if ($propertyName === null) {
            return null;
        }
        // split on upper-case letters, capitalize first
        $words = preg_split('/(?=[A-Z])/', (string) $propertyName) ?: [];
        $joined = implode(' ', array_filter($words, fn ($w) => $w !== ''));
        return ucfirst($joined);
    }
}
