<?php

declare(strict_types=1);

namespace Aurelia\Kernel;

class KernelException extends \RuntimeException implements \Psr\Container\ContainerExceptionInterface
{
    private const MESSAGES = [
        KernelError::NoRegistrationForInterface->value => "No registration for interface: '{{0}}'",
        KernelError::NoneResolverFound->value => "'{{0}}' was registered with \"none\" resolver, are you injecting the right key?",
        KernelError::CyclicDependency->value => 'Cyclic dependency found: {{0}}',
        KernelError::NoFactory->value => 'Resolver for {{0}} returned a null factory',
        KernelError::InvalidResolverStrategy->value => 'Invalid resolver strategy specified: {{0}}. Did you assign an invalid strategy value?',
        KernelError::UnableAutoRegister->value => 'Unable to autoregister dependency: {{0}}',
        KernelError::ResourceAlreadyExists->value => 'Resource key "{{0}}" already registered',
        KernelError::UnableResolveKey->value => 'Unable to resolve key: {{0}}',
        KernelError::UnableJitNonConstructor->value => "Attempted to jitRegister something that is not a constructor: '{{0}}'. Did you forget to register this resource?",
        KernelError::NoJitIntrinsicType->value => 'Attempted to jitRegister an intrinsic type: "{{0}}". Did you forget to add #[Inject(Key)]',
        KernelError::NullResolverFromRegister->value => 'Invalid resolver, null returned from the static register method.',
        KernelError::NoJitInterface->value => 'Attempted to jitRegister an interface: {{0}}',
        KernelError::NoInstanceProvided->value => "Cannot call resolve '{{0}}' before calling prepare or after calling dispose.",
        KernelError::NullUndefinedKey->value => 'Key cannot be null. Are you trying to inject/register something that does not exist with DI?',
        KernelError::NoConstructNativeFn->value => "'{{0}}' is a native function and cannot be safely constructed by DI. If this is intentional, please use a callback or cachedCallback resolver.",
        KernelError::NoActiveContainerForResolve->value => 'There is not a currently active container to resolve "{{0}}". Are you trying to "new Class(...)" that has a resolve(...) call?',
        KernelError::InvalidNewInstanceOnInterface->value => "Failed to instantiate '{{0}}' via #[Inject(new NewInstanceOf(...))]/NewInstanceForScope, there's no registration and no default implementation, or the default implementation does not result in factory for constructing the instances.",
        KernelError::EventAggregatorPublishInvalidEventName->value => "Invalid channel name or instance: '{{0}}'.",
        KernelError::EventAggregatorSubscribeInvalidEventName->value => 'Invalid channel name or type: {{0}}.',
        KernelError::FirstDefinedNoValue->value => 'No defined value found when calling firstDefined()',
        KernelError::InvalidModuleTransformInput->value => 'Invalid module transform input: {{0}}. Expected object or array.',
        KernelError::InvalidInjectUsage->value => "The #[Inject] attribute on the target ('{{0}}') type '{{1}}' is not supported.",
        KernelError::ResourceKeyAlreadyRegistered->value => "Resource key '{{0}}' has already been registered.",
        KernelError::FactoryNotConstructableResolved->value => "The resolved factory for key '{{0}}' is not constructable.",
        KernelError::NotAFunction->value => "'{{0}}' is not a function.",
    ];

    final public function __construct(
        public readonly KernelError $errorCode,
        string $message,
    ) {
        parent::__construct(sprintf('AUR%04d: %s', $errorCode->value, $message), $errorCode->value);
    }

    public static function create(KernelError $code, mixed ...$details): static
    {
        $message = self::MESSAGES[$code->value];
        foreach ($details as $i => $detail) {
            $message = str_replace('{{' . $i . '}}', self::stringify($detail), $message);
        }
        return new static($code, $message);
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_scalar($value) || $value === null => var_export($value, true),
            $value instanceof \Stringable => (string) $value,
            is_object($value) => $value::class,
            is_array($value) => implode(',', array_map(self::stringify(...), $value)),
            default => get_debug_type($value),
        };
    }
}
