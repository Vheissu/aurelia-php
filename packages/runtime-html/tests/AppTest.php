<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\Kernel\DI;
use Aurelia\RuntimeHtml\AppTask;
use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Bindable;
use Aurelia\RuntimeHtml\HtmlOnlyElement;
use Aurelia\RuntimeHtml\Request;
use Aurelia\RuntimeHtml\Resources;
use Aurelia\RuntimeHtml\ResourceResolver;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * App-level specs: Aurelia::handle(), renderToString(), AppTask hooks.
 */
final class AppTest extends TestCase
{
    #[Test]
    public function request_header_lookup_is_case_insensitive_and_joins_lists(): void
    {
        $r = new Request('GET', '/', headers: ['ACCEPT-Language' => 'de-AT', 'X-Multi' => ['a', 'b']]);
        $this->assertSame('de-AT', $r->header('accept-language'));
        $this->assertSame('a, b', $r->header('x-multi'));
        $this->assertSame('fallback', $r->header('missing', 'fallback'));
        $this->assertNull($r->header('missing'));
    }

    #[Test]
    public function later_element_definition_overrides_the_def_resource_key(): void
    {
        // re-registering a name must update `au:resource:*-def:*` too —
        // ResourceResolver::el() resolves the last definition, not the first
        $container = DI::createContainer();
        Resources::registerDefinition($container, new ElementComponentDefinition(
            name: 'dupe-el',
            type: HtmlOnlyElement::class,
            template: '<i>one</i>',
        ));
        Resources::registerDefinition($container, new ElementComponentDefinition(
            name: 'dupe-el',
            type: HtmlOnlyElement::class,
            template: '<i>two</i>',
        ));
        $this->assertSame('<i>two</i>', (new ResourceResolver())->el($container, 'dupe-el')?->template);
    }

    #[Test]
    public function handle_renders_document_shell(): void
    {
        $au = new Aurelia();
        $au->app(ShellApp::class, '<!doctype html><html><head><title>T</title></head><body><shell-app></shell-app></body></html>');
        $response = $au->handle(new Request('GET', '/'));
        $this->assertSame(200, $response->status);
        $body = $response->body;
        $this->assertStringContainsString('<!DOCTYPE html>', $body);
        $this->assertStringContainsString('<title>T</title>', $body);
        $this->assertStringContainsString('<shell-app>', $body);
        $this->assertStringContainsString('shell content', $body);
    }

    #[Test]
    public function handle_registers_request_in_container(): void
    {
        $au = new Aurelia();
        $au->app(ShellApp::class);
        $request = new Request('POST', '/form', ['a' => 'b'], [], 'body', ['f' => '1']);
        $response = $au->handle($request);
        $this->assertSame(200, $response->status);
        $seen = RequestInApp::$seen;
        $this->assertSame('/form', $seen?->path);
        $this->assertSame('POST', $seen?->method);
    }

    #[Test]
    public function render_to_string_binds_bindables(): void
    {
        $au = new Aurelia();
        $html = $au->renderToString(GreetApp::class, ['who' => 'world']);
        $this->assertStringContainsString('hello world', $html);
    }

    #[Test]
    public function app_task_runs_around_render(): void
    {
        $order = [];
        $au = new Aurelia();
        $au->register(AppTask::creating(static function () use (&$order) {
            $order[] = 'creating';
        }));
        $au->register(AppTask::hydrating(static function () use (&$order) {
            $order[] = 'hydrating';
        }));
        $au->register(AppTask::activating(static function () use (&$order) {
            $order[] = 'activating';
        }));
        $au->register(AppTask::activated(static function () use (&$order) {
            $order[] = 'activated';
        }));
        $au->app(GreetApp::class, '<html><body><greet-app who="x"></greet-app></body></html>');
        $au->handle(new Request('GET', '/'));
        $this->assertSame(['creating', 'hydrating', 'activating', 'activated'], $order);
    }

    #[Test]
    public function response_headers_and_send(): void
    {
        $au = new Aurelia();
        $au->app(GreetApp::class);
        $response = $au->handle(new Request('GET', '/'));
        $this->assertSame('text/html; charset=utf-8', $response->headers['Content-Type'] ?? null);
    }

    #[Test]
    public function no_request_state_leaks_between_handles(): void
    {
        $au = new Aurelia();
        $au->app(ShellApp::class, '<html><body><shell-app></shell-app></body></html>');
        RequestInApp::$seen = null;
        $au->handle(new Request('GET', '/one'));
        $first = RequestInApp::$seen;
        $au->handle(new Request('GET', '/two'));
        $second = RequestInApp::$seen;
        $this->assertSame('/one', $first?->path);
        $this->assertSame('/two', $second?->path);
    }

    #[Test]
    public function component_injects_the_requests_html_document(): void
    {
        $au = new Aurelia();
        $au->app(DocApp::class, '<html><body><doc-app></doc-app></body></html>');
        DocApp::$seen = [];
        $au->handle(new Request('GET', '/one'));
        $au->handle(new Request('GET', '/two'));
        $this->assertCount(2, DocApp::$seen);
        // each request gets its own document, and it is the one the
        // request rendered into
        $this->assertNotSame(DocApp::$seen[0], DocApp::$seen[1]);
        $this->assertNotNull(DocApp::$seen[0]->querySelector('doc-app main'));
        $this->assertNotNull(DocApp::$seen[1]->querySelector('doc-app main'));
    }
}

#[CustomElement(name: 'shell-app', template: '<main>shell content</main>')]
class ShellApp
{
    public function __construct(?Request $request = null)
    {
        RequestInApp::$seen = $request;
    }
}

class RequestInApp
{
    public static ?Request $seen = null;
}

#[CustomElement(name: 'greet-app', template: 'hello ${who}')]
class GreetApp
{
    #[Bindable]
    public string $who = '';
}

#[CustomElement(name: 'doc-app', template: '<main>doc</main>')]
class DocApp
{
    /** @var list<\Dom\HTMLDocument> */
    public static array $seen = [];

    public function __construct(\Dom\HTMLDocument $doc)
    {
        self::$seen[] = $doc;
    }
}
