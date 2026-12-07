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
use Aurelia\RuntimeHtml\Response;
use Aurelia\RuntimeHtml\ResponseContext;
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
    public function response_context_sets_status_headers_and_cookies(): void
    {
        $au = new Aurelia();
        $au->app(StatusApp::class, '<!doctype html><html><body><status-app></status-app></body></html>');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertSame(422, $r->status);
        $this->assertSame('no-store', $r->header('cache-control'));
        // 'content-type' override replaced the default without duplicating
        $this->assertSame('text/x-custom', $r->header('Content-Type'));
        $ct = array_filter(array_keys($r->headers), fn ($k) => strcasecmp($k, 'Content-Type') === 0);
        $this->assertCount(1, $ct);
        $cookies = (array) ($r->headers['Set-Cookie'] ?? []);
        $this->assertCount(2, $cookies);
        $this->assertStringContainsString('sess=abc', $cookies[0]);
        $this->assertStringContainsString('HttpOnly', $cookies[0]);
        $this->assertStringContainsString('SameSite=Lax', $cookies[0]);
        $this->assertStringContainsString('pref=dark', $cookies[1]);
        $this->assertStringContainsString('SameSite=Strict', $cookies[1]);
        $this->assertStringContainsString('Secure', $cookies[1]);
        $this->assertStringContainsString('<i>ok</i>', $r->body);
    }

    #[Test]
    public function response_context_is_request_scoped(): void
    {
        $au = new Aurelia();
        $au->app(FlagApp::class, '<!doctype html><html><body><flag-app></flag-app></body></html>');
        $r1 = $au->handle(new Request('GET', '/', ['flag' => '1']));
        $this->assertSame(418, $r1->status);
        $this->assertSame('on', $r1->header('X-Flag'));
        // request 2 gets a fresh context — nothing leaks
        $r2 = $au->handle(new Request('GET', '/'));
        $this->assertSame(200, $r2->status);
        $this->assertNull($r2->header('X-Flag'));
    }

    #[Test]
    public function response_context_header_rejects_crlf(): void
    {
        $ctx = new ResponseContext();
        foreach ([
            fn () => $ctx->header("X-A\r\nInjected: 1", 'v'),
            fn () => $ctx->header('X-A', "v\nInjected: 1"),
            fn () => $ctx->cookie('a=b', 'v'),
        ] as $fn) {
            try {
                $fn();
                $this->fail('expected InvalidArgumentException');
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    #[Test]
    public function response_helpers_are_immutable(): void
    {
        $r = new Response(200, ['Content-Type' => 'text/html'], 'b');
        $this->assertSame('text/html', $r->header('content-TYPE'));
        $this->assertSame('d', $r->header('X-Missing', 'd'));

        $r2 = $r->withStatus(404)->withHeader('X-A', '1');
        $this->assertSame(200, $r->status);
        $this->assertSame(404, $r2->status);
        $this->assertSame('1', $r2->header('x-a'));
        $this->assertNull($r->header('X-A'));

        // appended values promote to a list; replace removes every case
        $r3 = $r2->withHeader('Set-Cookie', 'a=1')->withHeader('set-cookie', 'b=2', replace: false);
        $this->assertSame('a=1, b=2', $r3->header('SET-COOKIE'));
        $r4 = $r3->withHeader('SET-cookie', 'z=9');
        $this->assertSame('z=9', $r4->header('set-cookie'));

        try {
            $r->withHeader("X\nY", 'v');
            $this->fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
        }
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

#[CustomElement(name: 'status-app', template: '<i>ok</i>')]
final class StatusApp
{
    public function __construct(ResponseContext $response)
    {
        $response->status(422)
            ->header('Cache-Control', 'no-store')
            ->header('content-type', 'text/x-custom')
            ->cookie('sess', 'abc')
            ->cookie('pref', 'dark', ['sameSite' => 'Strict', 'secure' => true]);
    }
}

#[CustomElement(name: 'flag-app', template: '<i>f</i>')]
final class FlagApp
{
    public function __construct(?Request $request = null, ?ResponseContext $response = null)
    {
        if (($request?->query['flag'] ?? null) === '1') {
            $response?->status(418)->header('X-Flag', 'on');
        }
    }
}
