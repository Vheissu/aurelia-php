<?php

declare(strict_types=1);

namespace Aurelia\Dialog\Tests;

use Aurelia\Dialog\DialogConfiguration;
use Aurelia\Dialog\DialogController;
use Aurelia\Dialog\DialogException;
use Aurelia\Dialog\DialogGlobalSettings;
use Aurelia\Dialog\DialogService;
use Aurelia\Kernel\DI;
use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Request;
use Aurelia\Router\Route;
use Aurelia\Router\RouteNode;
use Aurelia\Router\RouterConfiguration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;



#[CustomElement(name: 'confirm-dialog', template: '<p>Delete <b>${item}</b>?</p><form method="dialog"><button>OK</button></form>')]
final class ConfirmDialog
{
    public mixed $item = null;
    public mixed $activatedWith = null;

    public function activate(mixed $model): void
    {
        $this->activatedWith = $model;
        $this->item = $model['item'] ?? null;
    }
}

#[CustomElement(name: 'guarded-dialog', template: '<p>never</p>')]
final class GuardedDialog
{
    public function canActivate(mixed $model): bool
    {
        return ($model['allow'] ?? false) === true;
    }
}

#[CustomElement(name: 'closing-dialog', template: '<p>closing</p>')]
final class ClosingDialog
{
    public function __construct(private readonly DialogController $controller)
    {
    }

    public function activate(mixed $model): void
    {
        if (($model['close'] ?? null) === true) {
            $this->controller->ok('done');
        }
    }
}

#[CustomElement(name: 'cap-dlg', template: '<p>cap</p>')]
final class ControllerCapturingDialog
{
    public static mixed $capturedModel = null;
    public static mixed $capturedSettings = null;

    public function __construct(DialogController $controller)
    {
        self::$capturedModel = $controller->model;
        self::$capturedSettings = $controller->settings;
    }
}

#[CustomElement(name: 'plain-root', template: '<p>main</p>')]
final class PlainRoot
{
    public function __construct(DialogService $dialogs)
    {
        $dialogs->open(['component' => ConfirmDialog::class, 'model' => ['item' => 'item-7']]);
    }
}

#[CustomElement(name: 'cap-root', template: '<p>x</p>')]
final class ControllerCapturingRoot
{
    public function __construct(DialogService $dialogs)
    {
        $dialogs->open(['component' => ControllerCapturingDialog::class, 'model' => 'captured-model']);
    }
}

#[CustomElement(name: 'stack-root', template: '<p>s</p>')]
final class StackingRoot
{
    public function __construct(DialogService $dialogs)
    {
        $dialogs->open(['template' => '<i>First dialog</i>', 'model' => null]);
        $dialogs->open(['template' => '<i>Second dialog</i>', 'model' => null]);
    }
}

#[CustomElement(name: 'tpl-root', template: '<p>t</p>')]
final class TemplateOnlyRoot
{
    public function __construct(DialogService $dialogs)
    {
        $dialogs->open(['template' => '<b>inline tpl</b>']);
    }
}

#[CustomElement(name: 'routed-root', template: '<au-viewport></au-viewport>')]
#[Route(path: '', routes: [['path' => 'items/:id', 'component' => ItemsPage::class]])]
final class RoutedRoot
{
}

#[CustomElement(name: 'items-page', template: '<p>items ${id}</p>')]
final class ItemsPage
{
    public mixed $id = null;

    public function __construct(private readonly DialogService $dialogs, private readonly Request $request)
    {
    }

    public function loading(array $params, RouteNode $next, ?RouteNode $current): void
    {
        $this->id = $params['id'] ?? null;
        if (($this->request->query['confirm'] ?? null) === 'delete') {
            $this->dialogs->open(['component' => ConfirmDialog::class, 'model' => ['item' => $this->id]]);
        }
    }
}

final class DialogTest extends TestCase
{
    private function doc(): \Dom\HTMLDocument
    {
        return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body><my-app></my-app></body></html>');
    }

    /**
     * @param class-string|object $component
     */
    private function render(object|string $component): string
    {
        $au = new Aurelia();
        $au->register(DialogConfiguration::customize());
        $au->app($component, $this->doc());
        return $au->handle(new Request('GET', '/'))->body;
    }

    #[Test]
    public function dialog_renders_as_native_dialog_at_end_of_body(): void
    {
        $body = $this->render(PlainRoot::class);
        $this->assertStringContainsString('<dialog open="">', $body);
        $this->assertStringContainsString('Delete <b>item-7</b>?', $body);
        $this->assertStringContainsString('<form method="dialog">', $body);
        $this->assertMatchesRegularExpression('/<dialog open="">.*<\/dialog>\s*<\/body>/s', $body);
    }

    #[Test]
    public function activate_receives_the_model(): void
    {
        $service = new DialogService(DI::createContainer(), new DialogGlobalSettings());
        $result = $service->open(['component' => ConfirmDialog::class, 'model' => ['item' => 'x']]);
        $this->assertTrue($result->opened);
        $this->assertFalse($result->wasCancelled);
        $this->assertSame(['item' => 'x'], $result->controller->model);
        $this->assertCount(1, $service->controllers());
    }

    #[Test]
    public function canActivate_false_suppresses_render_and_reports_cancelled(): void
    {
        $service = new DialogService(DI::createContainer(), new DialogGlobalSettings());
        $result = $service->open(['component' => GuardedDialog::class, 'model' => ['allow' => false]]);
        $this->assertFalse($result->opened);
        $this->assertTrue($result->wasCancelled);
        $this->assertSame([], $service->controllers());
    }

    #[Test]
    public function controller_ok_during_activate_suppresses_render(): void
    {
        $service = new DialogService(DI::createContainer(), new DialogGlobalSettings());
        $result = $service->open(['component' => ClosingDialog::class, 'model' => ['close' => true]]);
        $this->assertFalse($result->opened);
        $this->assertSame('ok', $result->status);
        $this->assertSame('done', $result->value);
    }

    #[Test]
    public function dialog_controller_is_injectable_and_exposes_settings_and_model(): void
    {
        $this->render(ControllerCapturingRoot::class);
        $this->assertSame('captured-model', ControllerCapturingDialog::$capturedModel);
        $this->assertInstanceOf(\Aurelia\Dialog\DialogSettings::class, ControllerCapturingDialog::$capturedSettings);
    }

    #[Test]
    public function dialogs_stack_in_open_order(): void
    {
        $body = $this->render(StackingRoot::class);
        $first = strpos($body, 'First dialog');
        $second = strpos($body, 'Second dialog');
        $this->assertNotFalse($first);
        $this->assertNotFalse($second);
        $this->assertLessThan($second, $first);
        $this->assertSame(2, substr_count($body, '<dialog open="">'));
    }

    #[Test]
    public function options_emit_closedby_and_backdrop_style(): void
    {
        $au = new Aurelia();
        $au->register(DialogConfiguration::customize(function (DialogGlobalSettings $s): void {
            $s->options = ['closedby' => 'any', 'overlayStyle' => 'background: rgba(0,0,0,.5)'];
        }));
        $au->app(StackingRoot::class, $this->doc());
        $body = $au->handle(new Request('GET', '/'))->body;
        $this->assertStringContainsString('closedby="any"', $body);
        $this->assertStringContainsString(':modal::backdrop{background: rgba(0,0,0,.5)}', $body);
    }

    #[Test]
    public function lock_implies_closedby_none(): void
    {
        $au = new Aurelia();
        $au->register(DialogConfiguration::customize(function (DialogGlobalSettings $s): void {
            $s->options = ['lock' => true];
        }));
        $au->app(StackingRoot::class, $this->doc());
        $body = $au->handle(new Request('GET', '/'))->body;
        $this->assertStringContainsString('closedby="none"', $body);
    }

    #[Test]
    public function template_only_dialog_renders(): void
    {
        $body = $this->render(TemplateOnlyRoot::class);
        $this->assertStringContainsString('<dialog open=""><div><b>inline tpl</b></div></dialog>', $body);
    }

    #[Test]
    public function settings_require_component_or_template(): void
    {
        $service = new DialogService(DI::createContainer(), new DialogGlobalSettings());
        $this->expectException(DialogException::class);
        $service->open(['model' => []]);
    }

    #[Test]
    public function open_from_loading_renders_page_plus_dialog(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::customize());
        $au->register(DialogConfiguration::customize());
        $au->app(RoutedRoot::class, $this->doc());
        $r = $au->handle(new Request('GET', '/items/2', query: ['confirm' => 'delete']));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('items 2', $r->body);
        $this->assertStringContainsString('Delete <b>2</b>?', $r->body);
    }

    #[Test]
    public function loading_without_query_renders_no_dialog(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::customize());
        $au->register(DialogConfiguration::customize());
        $au->app(RoutedRoot::class, $this->doc());
        $r = $au->handle(new Request('GET', '/items/2'));
        $this->assertSame(200, $r->status);
        $this->assertStringNotContainsString('<dialog', $r->body);
    }

    #[Test]
    public function dialogService_resolves_on_the_root_container_without_recursion(): void
    {
        $au = new Aurelia();
        $au->register(DialogConfiguration::customize());
        // resolving directly on the registering container must not
        // recurse — it yields a fresh, unregistered instance each time
        $a = $au->container->get(DialogService::class);
        $b = $au->container->get(DialogService::class);
        $this->assertInstanceOf(DialogService::class, $a);
        $this->assertInstanceOf(DialogService::class, $b);
    }

    #[Test]
    public function dialog_opened_via_createChild_renders_through_the_root_service(): void
    {
        $body = $this->render(ChildOpenRoot::class);
        // the child's base settings merge into each open() call, and the
        // dialog queues on the root service so the render task sees it
        $this->assertStringContainsString('<dialog open="">', $body);
        $this->assertStringContainsString('Delete <b>from-child-base</b>?', $body);
    }

    #[Test]
    public function custom_renderer_registered_on_root_resolves_via_di(): void
    {
        $au = new Aurelia();
        $au->register(DialogConfiguration::customize());
        $au->register(RendererDep::class, CustomRenderer::class);
        $au->app(CustomRendererRoot::class, $this->doc());
        $body = $au->handle(new Request('GET', '/'))->body;
        $this->assertStringContainsString('data-dep="injected-dep"', $body);
        $this->assertStringContainsString('renderer-injected', $body);
    }
}

#[CustomElement(name: 'child-open-root', template: '<p>main</p>')]
final class ChildOpenRoot
{
    public function __construct(DialogService $dialogs)
    {
        $dialogs->createChild(['model' => ['item' => 'from-child-base']])
            ->open(['component' => ConfirmDialog::class]);
    }
}

final class RendererDep
{
    public string $tag = 'injected-dep';
}

final class CustomRenderer
{
    public function __construct(private readonly RendererDep $dep)
    {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function render(\Dom\Element $dialogHost, DialogController $controller, array $options = []): \Aurelia\Dialog\DialogDomStandard
    {
        $doc = $dialogHost->ownerDocument ?? throw new \LogicException('host has no document');
        $wrapper = $doc->createElement('dialog');
        $wrapper->setAttribute('open', '');
        $wrapper->setAttribute('data-dep', $this->dep->tag);
        $host = $doc->createElement('div');
        $wrapper->appendChild($host);
        $dialogHost->appendChild($wrapper);
        return new \Aurelia\Dialog\DialogDomStandard($wrapper, $host, $controller, $options);
    }
}

#[CustomElement(name: 'custom-renderer-root', template: '<p>main</p>')]
final class CustomRendererRoot
{
    public function __construct(DialogService $dialogs)
    {
        $dialogs->open([
            'component' => ConfirmDialog::class,
            'model' => ['item' => 'renderer-injected'],
            'renderer' => CustomRenderer::class,
        ]);
    }
}
