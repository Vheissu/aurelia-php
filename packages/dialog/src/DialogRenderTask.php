<?php

declare(strict_types=1);

namespace Aurelia\Dialog;

use Aurelia\Kernel\Container;
use Aurelia\RuntimeHtml\AppRoot;
use Aurelia\RuntimeHtml\Rendering;



/**
 * The `activated` AppTask that materialises every dialog opened during the
 * request: the renderer wraps the content host in a `<dialog open>` at the
 * end of `<body>` (or the configured host), and the component is hydrated
 * and activated into it.
 *
 * @internal
 */
final class DialogRenderTask
{
    public static function run(Container $container): void
    {
        $service = $container->has(DialogService::class)
            ? $container->get(DialogService::class)
            : null;
        if (!$service instanceof DialogService) {
            return;
        }
        $pending = $service->drainPending();
        if ($pending === []) {
            return;
        }

        $root = $container->get(AppRoot::class);
        $doc = $root->document;
        $rootCtrl = $root->controller;
        if ($doc === null || $rootCtrl === null || $rootCtrl->session === null) {
            return;
        }
        $rendering = $container->get(Rendering::class);

        foreach ($pending as $item) {
            $controller = $item['controller'];
            if ($controller->closed) {
                continue;
            }
            $s = $controller->settings;

            $host = $s->host;
            if (is_string($host)) {
                $selector = $host;
                $host = $doc->querySelector($selector);
                if (!$host instanceof \Dom\Element) {
                    throw DialogException::create(DialogError::HostNotFound, $selector);
                }
            }
            $host ??= $doc->querySelector('body');
            if (!$host instanceof \Dom\Element) {
                throw DialogException::create(DialogError::HostNotFound, 'body');
            }

            $renderer = $s->renderer ?? DialogDomRendererStandard::class;
            if (is_string($renderer)) {
                $renderer = $item['container']->has($renderer, true)
                    ? $item['container']->get($renderer)
                    : new $renderer();
            }
            if (!is_object($renderer) || !method_exists($renderer, 'render')) {
                throw DialogException::create(DialogError::NoRenderer);
            }
            $dom = $renderer->render($host, $controller, $s->options);

            $rendering->activateRoutedComponent(
                $item['def'],
                $item['container'],
                $item['vm'],
                $rootCtrl,
                $dom->contentHost,
                $rootCtrl->session,
            );
        }
    }
}
