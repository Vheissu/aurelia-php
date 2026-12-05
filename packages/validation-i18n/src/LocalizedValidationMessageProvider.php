<?php

declare(strict_types=1);

namespace Aurelia\ValidationI18n;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\ExpressionParser\Ast\Expression;
use Aurelia\I18n\I18N;
use Aurelia\Validation\BaseValidationRule;
use Aurelia\Validation\ValidationMessageProvider;
use Aurelia\Validation\ValidationRuleAliasMessage;



/**
 * An i18n-backed `ValidationMessageProvider`: `withMessage`/`withMessageKey`
 * registrations still win; then the rule's message key (and the default
 * message text) are looked up in the loaded translations. Unmatched keys
 * fall back to the default English message templates.
 */
final class LocalizedValidationMessageProvider extends ValidationMessageProvider
{
    public function __construct(
        private readonly I18N $i18n,
        private readonly ?I18nKeyConfiguration $keyConfiguration = null,
        ?ExpressionParser $parser = null,
    ) {
        parent::__construct($parser ?? new ExpressionParser());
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

        if ($messageKey !== null) {
            $translated = $this->tryTranslate($messageKey);
            if ($translated !== null) {
                return $this->setMessage($rule, $translated);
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
        // only translate when the key exists — `tr()` echoes a missing key
        // back verbatim, which would render "ns:prefix.<template>" as text
        $translated = $this->tryTranslate($message);
        return $this->setMessage($rule, $translated ?? $message);
    }

    public function getDisplayName(string|int|null $propertyName, string|\Closure|null $displayName = null): ?string
    {
        if ($displayName !== null) {
            return $displayName instanceof \Closure ? $displayName() : $displayName;
        }
        if ($propertyName === null) {
            return null;
        }
        // untranslated display names fall back to the property name itself
        return $this->tryTranslate((string) $propertyName) ?? (string) $propertyName;
    }

    private function key(string $key): string
    {
        return $this->keyConfiguration?->key($key) ?? $key;
    }

    /**
     * Translates `$key` only when it exists in the loaded resources.
     */
    private function tryTranslate(string $key): ?string
    {
        $fullKey = $this->key($key);
        return $this->i18n->translator->translate($fullKey, [], $this->i18n->getLocale());
    }
}
