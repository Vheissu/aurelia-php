<?php

declare(strict_types=1);

namespace Aurelia\Twig;

use Aurelia\Kernel\Container;
use Aurelia\RuntimeHtml\Resources;
use Aurelia\RuntimeHtml\TemplateRoots;
use Twig\Environment;
use Twig\TwigFilter;

/**
 * Builds the singleton `Twig\Environment`.
 *
 * Value converters become filters: every converter registered at build
 * time gets a named filter, and the undefined-filter callback covers
 * converters registered/discovered later — inside `{% if %}` blocks,
 * from app code during a request, etc. Core Twig filters win: a
 * converter named `upper` never shadows the stock `|upper` filter
 * (except `sanitize`, which Aurelia registers as HTML-safe).
 */
final class TwigEnvironmentFactory
{
    public static function create(Container $container): Environment
    {
        $options = $container->has(TwigOptions::class, true)
            ? $container->get(TwigOptions::class)
            : new TwigOptions();
        assert($options instanceof TwigOptions);

        $loader = new AureliaLoader();
        if ($container->has(TemplateRoots::class, true)) {
            foreach ($container->get(TemplateRoots::class)->all() as $dir) {
                $loader->addPath($dir);
            }
        }
        foreach ($options->paths as $dir) {
            $loader->addPath($dir);
        }

        $env = new Environment($loader, [
            'cache' => $options->cache ?? false,
            'debug' => $options->debug,
            'auto_reload' => $options->autoReload,
            'autoescape' => 'html',
            'strict_variables' => false,
            'charset' => 'UTF-8',
        ]);
        $env->setLexer(new ComponentTagLexer($env));
        if ($options->debug) {
            $env->addExtension(new \Twig\Extension\DebugExtension());
        }

        // filter names that must win over converters: Twig core (staged
        // filters init AFTER core and would otherwise override it) plus
        // user-supplied extensions
        $reserved = array_fill_keys(
            array_keys((new Environment(new \Twig\Loader\ArrayLoader()))->getFilters()),
            true,
        );
        foreach ($options->extensions as $ext) {
            $ext = is_object($ext) ? $ext : $container->invoke($ext);
            if (!$ext instanceof \Twig\Extension\ExtensionInterface) {
                throw TwigException::create(TwigError::InvalidExtension, get_debug_type($ext));
            }
            foreach ($ext->getFilters() as $filter) {
                $reserved[$filter->getName()] = true;
            }
            $env->addExtension($ext);
        }
        $env->addExtension(new AureliaExtension($container));

        // converters registered so far → named filters (core Twig and
        // user-extension filters keep precedence on shared names)
        foreach ($container->resourceKeys(Resources::CONVERTER_PREFIX) as $key) {
            $name = substr($key, strlen(Resources::CONVERTER_PREFIX));
            if (!isset($reserved[$name])) {
                $env->addFilter(self::converterFilter($name, $container));
            }
        }
        // late-registered converters (inside {% if %}, per-request, etc.)
        $env->registerUndefinedFilterCallback(
            static function (string $name) use ($container, $reserved): TwigFilter|false {
                $key = Resources::CONVERTER_PREFIX . $name;
                if (!isset($reserved[$name]) && $container->has($key, true)) {
                    return self::converterFilter($name, $container);
                }
                return false;
            },
        );

        return $env;
    }

    public static function converterFilter(string $name, Container $container): TwigFilter
    {
        return new TwigFilter(
            $name,
            static function (array $context, mixed $value, mixed ...$args) use ($container, $name): mixed {
                // request-bound converters (e.g. i18n's `t`) must come
                // from the rendering component's container, not the root
                $au = $context['_au'] ?? null;
                $converter = self::converter($au instanceof AuContext ? $au->container : $container, $name);
                if (is_object($converter) && method_exists($converter, 'toView')) {
                    return $converter->toView($value, ...$args);
                }
                if ($converter instanceof \Closure || is_callable($converter)) {
                    return $converter($value, ...$args);
                }
                throw TwigException::create(TwigError::UnknownConverter, $name);
            },
            [
                'needs_context' => true,
                'is_safe' => $name === 'sanitize' ? ['html'] : null,
            ],
        );
    }

    private static function converter(Container $container, string $name): mixed
    {
        $key = Resources::CONVERTER_PREFIX . $name;
        if (!$container->has($key, true)) {
            throw TwigException::create(TwigError::UnknownConverter, $name);
        }
        return $container->get($key);
    }
}
