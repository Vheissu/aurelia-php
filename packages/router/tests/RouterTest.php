<?php

declare(strict_types=1);

namespace Aurelia\Router\Tests;

use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\LifecycleHooks;
use Aurelia\RuntimeHtml\Request;
use Aurelia\Router\CurrentRoute;
use Aurelia\Router\Route;
use Aurelia\Router\RouteContext;
use Aurelia\Router\RouteNode;
use Aurelia\Router\Router;
use Aurelia\Router\RouterConfiguration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end router specs: `Aurelia::handle()` HTML output, status and
 * headers for the core routing features ported from
 * `packages/__tests__/src/router/` (smoke tests, href/load, hooks,
 * fallback, navigation model, base path, query params).
 */
final class RouterTest extends TestCase
{
    private static function au(array $options = [], array $extra = []): Aurelia
    {
        $au = new Aurelia();
        $au->register($options === []
            ? RouterConfiguration::class
            : RouterConfiguration::customize($options));
        foreach ($extra as $r) {
            $au->register($r);
        }
        $au->app(AppRoot::class, '<!doctype html><html><head><title></title></head><body><app-root></app-root></body></html>');
        return $au;
    }

    /** Mounts an alternate root component by its element name. */
    private static function auRoot(string $rootClass, string $elementName): Aurelia
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::class);
        $au->app($rootClass, "<!doctype html><html><head><title></title></head><body><{$elementName}></{$elementName}></body></html>");
        return $au;
    }

    // ---------------------------------------------------------- basics

    #[Test]
    public function empty_path_route_renders(): void
    {
        $r = self::au()->handle(new Request('GET', '/'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<h1>home</h1>', $r->body);
        $this->assertStringContainsString('<title>Home</title>', $r->body);
    }

    #[Test]
    public function route_with_param_renders_component_and_title(): void
    {
        $r = self::au()->handle(new Request('GET', '/users/42'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('user 42', $r->body);
        $this->assertStringContainsString('<title>User</title>', $r->body);
    }

    #[Test]
    public function unmatched_path_returns_404(): void
    {
        $r = self::au()->handle(new Request('GET', '/nope'));
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('<au-viewport></au-viewport>', $r->body);
    }

    #[Test]
    public function optional_param_matches_with_and_without_value(): void
    {
        $au = self::au();
        $r = $au->handle(new Request('GET', '/maybe/7'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('maybe(7)', $r->body);

        $r = $au->handle(new Request('GET', '/maybe'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('maybe()', $r->body);
    }

    #[Test]
    public function star_param_captures_the_rest(): void
    {
        $r = self::au()->handle(new Request('GET', '/docs/a/b/c'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('docs[a/b/c]', $r->body);
    }

    // ---------------------------------------------------------- nested

    #[Test]
    public function nested_child_route_renders_in_child_viewport(): void
    {
        $r = self::au()->handle(new Request('GET', '/profile/5/a/9'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<p>profile5 <au-viewport><b>A9</b></au-viewport></p>', $r->body);
    }

    #[Test]
    public function nested_parent_route_leaves_empty_child_viewport(): void
    {
        $r = self::au()->handle(new Request('GET', '/profile/5'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<p>profile5 <au-viewport></au-viewport></p>', $r->body);
    }

    #[Test]
    public function sibling_viewports_render_side_by_side(): void
    {
        $r = self::au()->handle(new Request('GET', '/dual/(left/3@left+right@right)'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString(
            '<au-viewport><em>L3</em></au-viewport>|<au-viewport><em>R</em></au-viewport>',
            $r->body,
        );
    }

    // ------------------------------------------------------ redirects

    #[Test]
    public function redirect_to_rewrites_with_params(): void
    {
        $r = self::au()->handle(new Request('GET', '/legacy/3'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<s>new 3</s>', $r->body);
    }

    #[Test]
    public function router_redirect_throws_302_response(): void
    {
        $r = self::au()->handle(new Request('GET', '/redir-api'));
        $this->assertSame(302, $r->status);
        $this->assertSame('/new/7', $r->headers['Location']);
    }

    // ------------------------------------------------------- fallback

    #[Test]
    public function route_config_fallback_renders_with_404(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::class);
        $au->app(FbApp::class, '<!doctype html><html><head><title></title></head><body><fb-app></fb-app></body></html>');
        $r = $au->handle(new Request('GET', '/nope'));
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('<u>fall!</u>', $r->body);
    }

    #[Test]
    public function viewport_fallback_renders_with_404(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::class);
        $au->register(FbEl::class);
        $au->app(VpFbApp::class, '<!doctype html><html><head><title></title></head><body><vp-fb-app></vp-fb-app></body></html>');
        $r = $au->handle(new Request('GET', '/sub/nope'));
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('<h><au-viewport><u>fall!</u></au-viewport></h>', $r->body);
    }

    #[Test]
    public function viewport_default_loads_route_path(): void
    {
        $r = self::au()->handle(new Request('GET', '/holder'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<div><au-viewport><em>R</em></au-viewport></div>', $r->body);
    }

    // ----------------------------------------------------------- hooks

    #[Test]
    public function can_load_false_returns_403(): void
    {
        $r = self::au()->handle(new Request('GET', '/deny'));
        $this->assertSame(403, $r->status);
        $this->assertStringNotContainsString('deny</s>', $r->body);
    }

    #[Test]
    public function can_load_string_redirects(): void
    {
        $r = self::au()->handle(new Request('GET', '/red'));
        $this->assertSame(302, $r->status);
        $this->assertSame('/new/7', $r->headers['Location']);
    }

    #[Test]
    public function loading_hook_receives_params_next_and_current(): void
    {
        $r = self::au()->handle(new Request('GET', '/users/5'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('user 5', $r->body);
        $this->assertSame('5', UserPage::$seenParams['id']);
        $this->assertInstanceOf(RouteNode::class, UserPage::$seenNext);
        $this->assertNull(UserPage::$seenCurrent);
    }

    #[Test]
    public function lifecycle_hook_class_can_load_guards_route(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::class);
        $au->register(GuardHooks::class);
        $au->app(HookedApp::class, '<!doctype html><html><head><title></title></head><body><hooked-app></hooked-app></body></html>');
        $r = $au->handle(new Request('GET', '/guarded'));
        $this->assertSame(403, $r->status);
    }

    // --------------------------------------------------------- load attr

    #[Test]
    public function load_attribute_generates_href_with_base(): void
    {
        $r = self::au(['basePath' => '/app'])->handle(new Request('GET', '/app/'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<a href="/app/users/9">u</a>', $r->body);
        $this->assertStringContainsString('<a href="/app/ctx/7">c</a>', $r->body);
    }

    #[Test]
    public function load_active_bind_writes_back_and_active_class_applies(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::customize(['activeClass' => 'on']));
        $au->app(ActiveApp::class, '<!doctype html><html><head><title></title></head><body><active-app></active-app></body></html>');

        $r = $au->handle(new Request('GET', '/ctx/3'));
        $this->assertStringContainsString('<a href="/ctx/3" class="on">C3</a>', $r->body);
        $this->assertStringContainsString('<a href="/ctx/7">C7</a>', $r->body);

        $r = $au->handle(new Request('GET', '/'));
        $this->assertStringContainsString('<a href="/ctx/3">C3</a>', $r->body);
    }

    // --------------------------------------------------------- href attr

    #[Test]
    public function href_attribute_resolves_relative_leaves_external_and_hash(): void
    {
        $r = self::au()->handle(new Request('GET', '/'));
        $this->assertStringContainsString('<a href="/users/5">u5</a>', $r->body);
        $this->assertStringContainsString('<a href="#frag">f</a>', $r->body);
        $this->assertStringContainsString('<a href="http://x.io">x</a>', $r->body);
        $this->assertStringContainsString('<a href="/abs">abs</a>', $r->body);
    }

    // -------------------------------------------------------- base path

    #[Test]
    public function base_href_document_tag_sets_base_path(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::class);
        $au->app(AppRoot::class, '<!doctype html><html><head><base href="/app/"><title></title></head><body><app-root></app-root></body></html>');
        $r = $au->handle(new Request('GET', '/app/users/2'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('user 2', $r->body);
        // generated links carry the base
        $r = $au->handle(new Request('GET', '/app/'));
        $this->assertStringContainsString('href="/app/users/9"', $r->body);
    }

    #[Test]
    public function base_path_option_overrides_document(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::customize(['basePath' => '/v2']));
        $au->app(AppRoot::class, '<!doctype html><html><head><base href="/app/"><title></title></head><body><app-root></app-root></body></html>');
        $r = $au->handle(new Request('GET', '/v2/users/2'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('user 2', $r->body);
    }

    // ------------------------------------------------------ query params

    #[Test]
    public function query_params_exposed_via_current_route_and_route_parameters(): void
    {
        $r = self::au()->handle(new Request('GET', '/search?q=hi&p=2'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('q=none', $r->body);
        $this->assertStringContainsString('qp={"q":"hi","p":"2"}', $r->body);
    }

    #[Test]
    public function treat_query_as_parameters_merges_into_hook_params(): void
    {
        $r = self::au(['treatQueryAsParameters' => true])->handle(new Request('GET', '/search?q=hi&p=2'));
        $this->assertStringContainsString('q=hi', $r->body);
    }

    // ---------------------------------------------------- injectables

    #[Test]
    public function current_route_and_route_context_inject(): void
    {
        $r = self::au()->handle(new Request('GET', '/ctx/9'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('CTX 9|ctx/9|{"a":"9"}', $r->body);
    }

    #[Test]
    public function router_injects_as_request_scoped_singleton(): void
    {
        $r = self::au()->handle(new Request('GET', '/rt-check'));
        $this->assertStringContainsString('same-router', $r->body);
        $this->assertStringContainsString('rt same-router 8', $r->body);
    }

    // --------------------------------------------------- nav model

    #[Test]
    public function navigation_model_marks_active_route(): void
    {
        $r = self::au()->handle(new Request('GET', '/ctx/4'));
        $this->assertStringContainsString('NAV[home:0]', $r->body);
        $this->assertStringContainsString('[ctx:1]', $r->body);
    }

    // ------------------------------------------------------- titles

    #[Test]
    public function title_builds_with_separator_from_parent_and_child(): void
    {
        $r = self::au()->handle(new Request('GET', '/profile/5/a/9'));
        $this->assertStringContainsString('<title>Child A | Prof</title>', $r->body);
    }

    #[Test]
    public function custom_title_builder_option_is_used(): void
    {
        $r = self::au(['title' => fn ($tree) => 'BUILT:' . $tree->toPath()])
            ->handle(new Request('GET', '/users/1'));
        $this->assertStringContainsString('<title>BUILT:users/1</title>', $r->body);
    }

    #[Test]
    public function empty_path_child_route_renders_as_viewport_default(): void
    {
        $r = self::auRoot(DefaultChildApp::class, 'dc-app')->handle(new Request('GET', '/dash'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<h2>shell</h2><au-viewport><b>default-child</b></au-viewport>', $r->body);
        $this->assertStringContainsString('<title>Def | Shell</title>', $r->body);
    }

    #[Test]
    public function empty_path_child_alongside_param_route(): void
    {
        $au = self::auRoot(DefaultChildApp::class, 'dc-app');
        $r = $au->handle(new Request('GET', '/dash/3'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<au-viewport><b>detail3</b></au-viewport>', $r->body);
    }

    #[Test]
    public function fallback_page_current_route_carries_request_path(): void
    {
        $r = self::auRoot(PathFbApp::class, 'pfb-app')->handle(new Request('GET', '/nope/deep'));
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('<p>404 nope/deep</p>', $r->body);
    }

    #[Test]
    public function star_param_captures_residue(): void
    {
        $r = self::au()->handle(new Request('GET', '/docs/a/b/c'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('docs[a/b/c]', $r->body);
    }

    #[Test]
    public function load_with_route_id_and_params_generates_href(): void
    {
        $r = self::au()->handle(new Request('GET', '/'));
        $this->assertStringContainsString('href="/ctx/7"', $r->body);
    }

    #[Test]
    public function nested_title_joins_parent_and_child(): void
    {
        $r = self::auRoot(DefaultChildApp::class, 'dc-app')->handle(new Request('GET', '/dash/3'));
        $this->assertStringContainsString('<title>Detail | Shell</title>', $r->body);
    }

    #[Test]
    public function optional_param_child_route_matches_with_and_without_value(): void
    {
        $au = self::auRoot(OptChildApp::class, 'oc-app');
        $r = $au->handle(new Request('GET', '/opt'));
        $this->assertStringContainsString('<au-viewport><i>oc()</i></au-viewport>', $r->body);
        $r = $au->handle(new Request('GET', '/opt/5'));
        $this->assertStringContainsString('<au-viewport><i>oc(5)</i></au-viewport>', $r->body);
    }

    // ------------------------------------------- generated-url contexts

    #[Test]
    public function route_id_resolved_in_ancestor_builds_url_from_resolving_context(): void
    {
        $r = self::auRoot(GuApp::class, 'gu-app')->handle(new Request('GET', '/ulist'));
        $this->assertSame(200, $r->status);
        // `udet` is a top-level sibling; its params fill the path, and the
        // href is rooted at the resolving context — never /ulist/ulist/7
        $this->assertStringContainsString('<a href="/ulist/7">d</a>', $r->body);
        $this->assertStringNotContainsString('ulist/ulist', $r->body);
        $this->assertStringNotContainsString('udet(', $r->body);
        // params not consumed by the path become query string
        $this->assertStringContainsString('<a href="/ulist/9?x=1">q</a>', $r->body);
    }

    #[Test]
    public function route_id_resolved_from_leaf_also_fills_path_params(): void
    {
        $r = self::auRoot(GuApp::class, 'gu-app')->handle(new Request('GET', '/ulist/2'));
        $this->assertSame(200, $r->status);
        // route id + matching path params => filled path, not udet(id=8)
        $this->assertStringContainsString('<a href="/ulist/8">d8</a>', $r->body);
        $this->assertStringNotContainsString('udet(', $r->body);
    }

    #[Test]
    public function bare_relative_load_from_leaf_stays_context_relative(): void
    {
        $r = self::auRoot(GuApp::class, 'gu-app')->handle(new Request('GET', '/ulist/2'));
        // TS parity: a bare path appends under the current context
        $this->assertStringContainsString('<a href="/ulist/2/ulist">b1</a>', $r->body);
        // ../ selects the parent context; / selects the root context
        $this->assertStringContainsString('<a href="/ulist">b2</a>', $r->body);
        $this->assertStringContainsString('<a href="/ulist">b3</a>', $r->body);
    }

    #[Test]
    public function route_id_resolved_in_mid_level_ancestor_prepends_its_own_prefix(): void
    {
        // `gs-b` lives in the `gsect` child-route context; resolving it
        // from `gsect/gsa` must produce /gsect/gsb, not /gsa/gsb or /gsb
        $r = self::auRoot(GuApp::class, 'gu-app')->handle(new Request('GET', '/gsect/gsa'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<a href="/gsect/gsb/5">sib</a>', $r->body);
        $this->assertStringNotContainsString('gsa/gsb', $r->body);
        $this->assertStringNotContainsString('gsb(', $r->body);
    }
}

// ================================================================ fixtures

#[CustomElement(name: 'home-page', template: '<h1>home</h1><nav><a load="users/9">u</a><a load="route: /ctx; params.bind: {a: 7}">c</a><a href="users/5">u5</a><a href="#frag">f</a><a href="/abs">abs</a><a href="http://x.io">x</a></nav>')]
#[Route(path: '', title: 'Home', nav: true, id: 'home')]
final class HomePage
{
}

#[CustomElement(name: 'user-page', template: '<h1>user ${id}</h1>')]
#[Route(path: 'users/:id', title: 'User')]
final class UserPage
{
    public static array $seenParams = [];
    public static ?RouteNode $seenNext = null;
    public static ?RouteNode $seenCurrent = null;

    public string $id = '';

    /** @param array<string,string> $params */
    public function loading(array $params, ?RouteNode $next = null, ?RouteNode $current = null): void
    {
        self::$seenParams = $params;
        self::$seenNext = $next;
        self::$seenCurrent = $current;
        $this->id = $params['id'] ?? '';
    }
}

#[CustomElement(name: 'maybe-page', template: '<i>maybe(${id})</i>')]
#[Route(path: 'maybe/:id?')]
final class MaybePage
{
    public string $id = '';
    public function loading(array $p): void
    {
        $this->id = $p['id'] ?? '';
    }
}

#[CustomElement(name: 'docs-page', template: '<i>docs[${rest}]</i>')]
#[Route(path: 'docs/*rest')]
final class DocsPage
{
    public string $rest = '';
    public function loading(array $p): void
    {
        $this->rest = $p['rest'] ?? '';
    }
}

#[CustomElement(name: 'child-a', template: '<b>A${x}</b>')]
final class ChildA
{
    public string $x = '';
    public function loading(array $p): void
    {
        $this->x = $p['x'] ?? '';
    }
}

#[CustomElement(name: 'child-b', template: '<em>R</em>')]
final class ChildB
{
}

#[CustomElement(name: 'profile-page', template: '<p>profile${id} <au-viewport></au-viewport></p>')]
#[Route(path: 'profile/:id', title: 'Prof', routes: [
    ['path' => 'a/:x', 'component' => ChildA::class, 'title' => 'Child A'],
])]
final class ProfilePage
{
    public string $id = '';
    public function loading(array $p): void
    {
        $this->id = $p['id'] ?? '';
    }
}

#[CustomElement(name: 'left-pane', template: '<em>L${id}</em>')]
final class LeftPane
{
    public string $id = '';
    public function loading(array $p): void
    {
        $this->id = $p['id'] ?? '';
    }
}

#[CustomElement(name: 'right-pane', template: '<em>R</em>')]
final class RightPane
{
}

#[CustomElement(name: 'dual-host', template: '<d><au-viewport name="left"></au-viewport>|<au-viewport name="right"></au-viewport></d>')]
#[Route(path: 'dual', routes: [
    ['path' => 'left/:id', 'component' => LeftPane::class],
    ['path' => 'right', 'component' => RightPane::class],
])]
final class DualHost
{
}

#[CustomElement(name: 'holder-page', template: '<div><au-viewport name="v" default="right"></au-viewport></div>')]
#[Route(path: 'holder', routes: [
    ['path' => 'right', 'component' => RightPane::class],
])]
final class HolderPage
{
}

#[CustomElement(name: 'old-page', template: '<s>old</s>')]
final class OldPage
{
}

#[CustomElement(name: 'new-page', template: '<s>new ${id}</s>')]
#[Route(path: 'new/:id')]
final class NewPage
{
    public string $id = '';
    public function loading(array $p): void
    {
        $this->id = $p['id'] ?? '';
    }
}

#[CustomElement(name: 'deny-page', template: '<s>deny</s>')]
#[Route(path: 'deny')]
final class DenyPage
{
    public function canLoad(array $p): bool
    {
        return false;
    }
}

#[CustomElement(name: 'redir-page', template: '<s>red</s>')]
#[Route(path: 'red')]
final class RedirPage
{
    public function canLoad(array $p): mixed
    {
        return 'new/7';
    }
}

#[CustomElement(name: 'api-redir', template: '<s>api</s>')]
#[Route(path: 'redir-api')]
final class ApiRedirPage
{
    public function __construct(private readonly Router $router)
    {
    }

    public function canLoad(array $p): mixed
    {
        // Router::redirect throws; handle() catches it into a 302
        $this->router->redirect('/new/7');
    }
}

#[CustomElement(name: 'search-page', template: '<i>q=${q} qp=${qp}</i>')]
#[Route(path: 'search')]
final class SearchPage
{
    public string $q = '';
    public string $qp = '';

    public function __construct(private readonly CurrentRoute $cr)
    {
    }

    public function loading(array $params): void
    {
        $this->q = $params['q'] ?? 'none';
        $this->qp = json_encode($this->cr->query);
    }
}

#[CustomElement(name: 'ctx-info', template: '<i>CTX ${info}NAV[${nav}]</i>')]
#[Route(path: 'ctx/:a', id: 'ctx', nav: true, title: 'Ctx')]
final class CtxInfo
{
    public string $info = '';
    public string $nav = '';

    public function __construct(
        private readonly RouteContext $ctx,
        private readonly CurrentRoute $cr,
    ) {
    }

    public function loading(array $p): void
    {
        $this->info = $p['a'] . '|' . $this->cr->path . '|' . json_encode($this->ctx->routeParameters());
        $parts = [];
        foreach ($this->ctx->routeConfigContext->root->navigationModel?->routes ?? [] as $r) {
            $parts[] = $r->id . ':' . (int) $r->isActive;
        }
        $this->nav = implode('][', $parts);
    }
}

#[CustomElement(name: 'rt-check', template: '<i>rt ${id}</i>')]
#[Route(path: 'rt-check')]
final class RtCheckPage
{
    public string $id = '';

    public function __construct(
        private readonly Router $router1,
        private readonly Router $router2,
    ) {
    }

    public function loading(array $p): void
    {
        $this->id = ($this->router2 === $this->router1 ? 'same-router ' : 'different ') . '8';
    }
}

#[CustomElement(name: 'app-root', template: '<au-viewport></au-viewport>')]
#[Route(routes: [
    HomePage::class,
    UserPage::class,
    MaybePage::class,
    DocsPage::class,
    ProfilePage::class,
    DualHost::class,
    HolderPage::class,
    ['path' => 'old', 'component' => OldPage::class],
    ['path' => 'legacy/:id', 'redirectTo' => 'new/:id'],
    NewPage::class,
    DenyPage::class,
    RedirPage::class,
    ApiRedirPage::class,
    SearchPage::class,
    CtxInfo::class,
    RtCheckPage::class,
])]
final class AppRoot
{
}

// ------------------------------------------------- fallback fixtures

#[CustomElement(name: 'fb-el', template: '<u>fall!</u>')]
final class FbEl
{
}

#[CustomElement(name: 'fb-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [
    ['path' => '', 'component' => HomePage::class],
], fallback: FbEl::class)]
final class FbApp
{
}

#[CustomElement(name: 'fb-host', template: '<h><au-viewport name="v" fallback="fb-el"></au-viewport></h>')]
#[Route(path: 'sub', routes: [['path' => 'ok', 'component' => HomePage::class]])]
final class VpFbHost
{
}

#[CustomElement(name: 'vp-fb-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [
    ['path' => '', 'component' => HomePage::class],
    VpFbHost::class,
])]
final class VpFbApp
{
}

// ------------------------------------------------- hook fixtures

#[LifecycleHooks]
final class GuardHooks
{
    public function canLoad(object $vm, array $params, ?RouteNode $next = null, ?RouteNode $current = null): bool
    {
        return false;
    }
}

#[CustomElement(name: 'guarded-page', template: '<s>guarded</s>')]
#[Route(path: 'guarded')]
final class GuardedPage
{
}

#[CustomElement(name: 'hooked-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [
    GuardedPage::class,
    ['path' => '', 'component' => HomePage::class],
])]
final class HookedApp
{
}

// ------------------------------------------------- active fixtures

#[CustomElement(name: 'active-app', template: '<nav><a load="route: /ctx; params.bind: {a: 7}; active.bind: a1">C7</a><a load="route: ctx/3; active.bind: a2">C3</a></nav><au-viewport></au-viewport>')]
#[Route(routes: [
    ['path' => '', 'component' => HomePage::class],
    CtxInfo::class,
])]
final class ActiveApp
{
    public bool $a1 = false;
    public bool $a2 = false;
}

#[CustomElement(name: 'def-child', template: '<b>default-child</b>')]
final class DefChild
{
}

#[CustomElement(name: 'det-child', template: '<b>detail${id}</b>')]
final class DetChild
{
    public string $id = '';
    public function loading(array $p): void
    {
        $this->id = $p['id'] ?? '';
    }
}

#[CustomElement(name: 'dash-shell', template: '<h2>shell</h2><au-viewport></au-viewport>')]
#[Route(path: 'dash', title: 'Shell', routes: [
    ['path' => '', 'component' => DefChild::class, 'title' => 'Def'],
    ['path' => ':id', 'component' => DetChild::class, 'title' => 'Detail'],
])]
final class DashShell
{
}

#[CustomElement(name: 'dc-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [DashShell::class])]
final class DefaultChildApp
{
}

#[CustomElement(name: 'path-fb', template: '<p>404 ${path}</p>')]
final class PathFb
{
    public string $path = '';
    public function __construct(CurrentRoute $cr)
    {
        $this->path = $cr->path;
    }
}

#[CustomElement(name: 'pfb-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [['path' => '', 'component' => HomePage::class]], fallback: PathFb::class)]
final class PathFbApp
{
}

#[CustomElement(name: 'sect-shell', template: '<au-viewport></au-viewport>')]
#[Route(path: 'sect', title: 'Sect', routes: [
    ['path' => 'sub', 'component' => DetChild::class, 'title' => 'Sub'],
])]
final class SectShell
{
}

#[CustomElement(name: 'na-app', template: '<nav><a load="route: sect; active.bind: on" class="${on ? \'on\' : \'\'}">S</a></nav><au-viewport></au-viewport>')]
#[Route(routes: [SectShell::class])]
final class NestedActiveApp
{
    public bool $on = false;
}

#[CustomElement(name: 'oc-child', template: '<i>oc(${id})</i>')]
final class OcChild
{
    public string $id = '';
    public function loading(array $p): void
    {
        $this->id = $p['id'] ?? '';
    }
}

#[CustomElement(name: 'opt-shell', template: '<au-viewport></au-viewport>')]
#[Route(path: 'opt', routes: [
    ['path' => ':id?', 'component' => OcChild::class],
])]
final class OptShell
{
}

#[CustomElement(name: 'oc-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [OptShell::class])]
final class OptChildApp
{
}


// ------------------------------------------ url-generation fixtures

#[CustomElement(name: 'gu-list', template: '<a load="route: udet; params.bind: {id: 7}">d</a><a load="route: udet; params.bind: {id: 9, x: 1}">q</a>')]
final class GuList
{
}

#[CustomElement(name: 'gu-detail', template: '<a load="ulist">b1</a><a load="../ulist">b2</a><a load="/ulist">b3</a><a load="route: udet; params.bind: {id: 8}">d8</a>')]
final class GuDetail
{
}

#[CustomElement(name: 'gs-a', template: '<a load="route: gsb; params.bind: {n: 5}">sib</a>')]
final class GsA
{
}

#[CustomElement(name: 'gs-b', template: '<i>b</i>')]
final class GsB
{
}

#[CustomElement(name: 'gsect', template: '<au-viewport></au-viewport>')]
#[Route(path: 'gsect', routes: [
    ['path' => 'gsa', 'component' => GsA::class],
    ['path' => 'gsb/:n', 'component' => GsB::class, 'id' => 'gsb'],
])]
final class GSect
{
}

#[CustomElement(name: 'gu-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [
    ['path' => 'ulist', 'component' => GuList::class],
    ['path' => 'ulist/:id', 'component' => GuDetail::class, 'id' => 'udet'],
    GSect::class,
])]
final class GuApp
{
}
