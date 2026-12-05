<?php

declare(strict_types=1);

namespace Aurelia\Twig;

/**
 * Twig view-engine error codes (AUR1601–AUR1607).
 */
enum TwigError: int
{
    case UnknownConverter = 1601;
    case InlineTemplateUnavailable = 1602;
    case RouteMissing = 1603;
    case ViewportOutsideRoute = 1604;
    case InvalidComposeComponent = 1605;
    case ComponentTagSyntax = 1606;
    case UnsupportedChild = 1607;
    case InvalidExtension = 1608;
    case MissingRenderContext = 1609;

    public function message(mixed ...$params): string
    {
        return match ($this) {
            self::UnknownConverter => "No value converter named '%s' is registered.",
            self::InlineTemplateUnavailable => 'The template for this component is not available through Twig (unsupported loader kind).',
            self::RouteMissing => "No route named '%s' exists.",
            self::ViewportOutsideRoute => '<au-viewport>/viewport() cannot render outside a routed context.',
            self::InvalidComposeComponent => 'au-compose component must be a class name, element name, ElementComponentDefinition, or view model instance; got %s.',
            self::ComponentTagSyntax => 'Component tag syntax error at line %d: %s.',
            self::UnsupportedChild => 'The node <%s> cannot be rendered inside a Twig template.',
            self::InvalidExtension => 'TwigOptions::extensions must contain Twig extension objects or classes; got %s.',
            self::MissingRenderContext => 'Aurelia tags and helpers only work in templates rendered by the Aurelia view engine (and their {%% include %%}s); Twig macros do not receive the render context.',
        };
    }
}
