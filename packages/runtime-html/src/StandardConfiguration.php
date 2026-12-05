<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

use Aurelia\ExpressionParser\ExpressionParser;
use Aurelia\Kernel\Container;
use Aurelia\Kernel\Registration;
use Aurelia\RuntimeHtml\Resources\BindingBehaviors;
use Aurelia\RuntimeHtml\Resources\CustomAttributes;
use Aurelia\RuntimeHtml\Resources\CustomElements;
use Aurelia\RuntimeHtml\Resources\TemplateControllers;
use Aurelia\RuntimeHtml\Resources\ValueConverters;

/**
 * Registers the core services + all built-in resources into a container —
 * the PHP equivalent of aurelia-core's StandardConfiguration.
 */
final class StandardConfiguration
{
    /**
     * Every built-in component class.
     *
     * @var list<class-string>
     */
    public const array COMPONENTS = [
        TemplateControllers\IfController::class,
        TemplateControllers\ElseController::class,
        TemplateControllers\RepeatController::class,
        TemplateControllers\WithController::class,
        TemplateControllers\SwitchController::class,
        TemplateControllers\CaseController::class,
        TemplateControllers\DefaultCaseController::class,
        TemplateControllers\PromiseController::class,
        TemplateControllers\PendingController::class,
        TemplateControllers\ThenController::class,
        TemplateControllers\CatchController::class,
        TemplateControllers\FulfilledAttributePattern::class,
        TemplateControllers\RejectedAttributePattern::class,
        TemplateControllers\PortalController::class,
        CustomElements\AuSlot::class,
        CustomElements\AuCompose::class,
        CustomAttributes\ShowAttribute::class,
        CustomAttributes\FocusAttribute::class,
        ValueConverters\SanitizeValueConverter::class,
        ValueConverters\UpperValueConverter::class,
        ValueConverters\LowerValueConverter::class,
        ValueConverters\UcfirstValueConverter::class,
        ValueConverters\TitleValueConverter::class,
        ValueConverters\TrimValueConverter::class,
        ValueConverters\CountValueConverter::class,
        ValueConverters\JsonValueConverter::class,
        ValueConverters\NumberValueConverter::class,
        ValueConverters\DateValueConverter::class,
        ValueConverters\JoinValueConverter::class,
        ValueConverters\SplitValueConverter::class,
        ValueConverters\SliceValueConverter::class,
        ValueConverters\FirstValueConverter::class,
        ValueConverters\LastValueConverter::class,
        ValueConverters\KeysValueConverter::class,
        ValueConverters\ValuesValueConverter::class,
        ValueConverters\ReverseValueConverter::class,
        ValueConverters\SortValueConverter::class,
        ValueConverters\FilterValueConverter::class,
        ValueConverters\MapValueConverter::class,
        ValueConverters\DefaultValueConverter::class,
        ValueConverters\TruncateValueConverter::class,
        ValueConverters\AbsValueConverter::class,
        ValueConverters\RoundValueConverter::class,
        ValueConverters\FloorValueConverter::class,
        ValueConverters\CeilValueConverter::class,
        ValueConverters\MinValueConverter::class,
        ValueConverters\MaxValueConverter::class,
        ValueConverters\SumValueConverter::class,
        BindingBehaviors\AttrBindingBehavior::class,
        BindingBehaviors\OneTimeBindingBehavior::class,
        BindingBehaviors\ToViewBindingBehavior::class,
        BindingBehaviors\FromViewBindingBehavior::class,
        BindingBehaviors\TwoWayBindingBehavior::class,
        BindingBehaviors\DebounceBindingBehavior::class,
        BindingBehaviors\ThrottleBindingBehavior::class,
        BindingBehaviors\SignalBindingBehavior::class,
        BindingBehaviors\UpdateTriggerBindingBehavior::class,
        BindingBehaviors\SelfBindingBehavior::class,
    ];

    /**
     * Register core services + built-ins. Called by `new Aurelia()`;
     * idempotent per container.
     */
    public static function register(Container $container): void
    {
        if (!$container->has(ExpressionParser::class)) {
            Registration::singleton(ExpressionParser::class, ExpressionParser::class)->register($container);
        }
        if (!$container->has(\Dom\HTMLDocument::class)) {
            Registration::callback(\Dom\HTMLDocument::class, fn () => \Dom\HTMLDocument::createEmpty())->register($container);
        }
        if (!$container->has(RuntimeConfiguration::class)) {
            Registration::cachedCallback(RuntimeConfiguration::class, fn (Container $c) => new RuntimeConfiguration($c))->register($container);
        }
        if (!$container->has(ResourceResolver::class)) {
            Registration::singleton(ResourceResolver::class, ResourceResolver::class)->register($container);
        }
        if (!$container->has(LifecycleHooksRegistry::class)) {
            Registration::singleton(LifecycleHooksRegistry::class, LifecycleHooksRegistry::class)->register($container);
        }
        if (!$container->has(Rendering::class)) {
            Registration::callback(Rendering::class, fn (Container $c) => new Rendering(
                $c->get(RuntimeConfiguration::class),
                $c->get(ResourceResolver::class),
                $c->get(LifecycleHooksRegistry::class),
            ))->register($container);
        }
        if (!$container->has(CompiledTemplateCache::class)) {
            Registration::singleton(CompiledTemplateCache::class, InMemoryCompiledTemplateCache::class)->register($container);
        }
        if (!$container->has(ViewEngines::class)) {
            Registration::instance(ViewEngines::class, new ViewEngines())->register($container);
        }
        if (!$container->has(TemplateRoots::class)) {
            Registration::instance(TemplateRoots::class, new TemplateRoots())->register($container);
        }
        if (!$container->has(ValueConverters\HtmlSanitizer::class)) {
            Registration::singleton(ValueConverters\HtmlSanitizer::class, ValueConverters\HtmlSanitizer::class)->register($container);
        }
        Resources::register($container, ...self::COMPONENTS);
    }
}
