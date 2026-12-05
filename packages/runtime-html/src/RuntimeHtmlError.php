<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml;

enum RuntimeHtmlError: int
{
    case RootNotFound = 701;
    case AureliaInstanceExistedInContainer = 702;
    case NoComponentOnApp = 703;
    case InvalidTemplate = 704;
    case ElseWithoutIf = 705;
    case SwitchInvalidUsage = 706;
    case SwitchNoMultipleDefault = 707;
    case PromiseInvalidUsage = 708;
    case RepeatExtraneousBinding = 709;
    case RepeatInvalidKeyCommand = 710;
    case RepeatInvalidContextualCommand = 711;
    case RefNotFound = 712;
    case NotSupportedViewRef = 713;
    case PortalTargetNotFound = 714;
    case PortalMethodNotFound = 715;
    case InvalidBindingCommandOnLet = 716;
    case InvalidScopeBehavior = 717;
    case InvalidRequest = 718;
    case NotAComponent = 719;
    case InvalidContainerless = 720;
    case UnknownBindableTarget = 721;
    case InvalidManifest = 722;
    case ViewEngineNotRegistered = 723;
    case EngineProjectionNotSupported = 724;
    case AmbiguousViewFiles = 725;

    public function message(): string
    {
        return match ($this) {
            self::RootNotFound => 'Aurelia root was not found. Have you called `aurelia.app(...)`?',
            self::AureliaInstanceExistedInContainer => 'An instance of Aurelia is already registered in this container or its ancestor.',
            self::NoComponentOnApp => 'There is no component specified in Aurelia#app.',
            self::InvalidTemplate => 'Invalid element definition template.',
            self::ElseWithoutIf => 'Invalid [else] usage. It should have an [if]-bounded element before it.',
            self::SwitchInvalidUsage => 'The parent of a [case] must be a [switch].',
            self::SwitchNoMultipleDefault => 'Multiple [default-case]s are not allowed under a [switch].',
            self::PromiseInvalidUsage => 'Invalid promise usage. The [pending]/[then]/[catch] template controllers must be inside a [promise].',
            self::RepeatExtraneousBinding => 'Invalid [repeat] usage. Binding "{{0}}" is not supported.',
            self::RepeatInvalidKeyCommand => 'Invalid [repeat] usage. `key` supports no binding command or "bind" only.',
            self::RepeatInvalidContextualCommand => 'Invalid [repeat] usage. `contextual` supports no binding command or "bind" only.',
            self::RefNotFound => 'No component or attribute resource named "{{0}}" was found on the element.',
            self::NotSupportedViewRef => 'The "view" ref target is not supported.',
            self::PortalTargetNotFound => 'Portal target "{{0}}" was not found in the document.',
            self::PortalMethodNotFound => 'Method "{{0}}" not found for portal lifecycle callback.',
            self::InvalidBindingCommandOnLet => 'Invalid binding command on <let>.',
            self::InvalidScopeBehavior => 'Invalid au-compose scopeBehavior "{{0}}". Expected "auto" or "scoped".',
            self::InvalidRequest => 'Invalid Request object.',
            self::NotAComponent => '"{{0}}" is not a custom element.',
            self::InvalidContainerless => 'Invalid containerless usage.',
            self::UnknownBindableTarget => 'Cannot bind to property "{{0}}" on {{1}}: templates may only write declared (public) properties.',
            self::InvalidManifest => 'Manifest file "{{0}}" did not return a resource map (expected [classes, templateOnly, templatePaths]).',
            self::ViewEngineNotRegistered => '"{{0}}" needs the \'{{1}}\' view engine; register its configuration (e.g. TwigConfiguration).',
            self::EngineProjectionNotSupported => 'Element "{{0}}" is rendered by the \'{{1}}\' view engine and cannot receive Aurelia projections — remove the content inside its tag or use an engine component tag in a .twig view.',
            self::AmbiguousViewFiles => '"{{0}}" has both an .html and a .twig view ({{1}} / {{2}}) — keep one.',
        };
    }
}
