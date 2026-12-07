<?php

declare(strict_types=1);

namespace Aurelia\Router\Tests;

use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\LifecycleHooks;
use Aurelia\RuntimeHtml\Request;
use Aurelia\RuntimeHtml\ResponseContext;
use Aurelia\Router\CurrentRoute;
use Aurelia\Router\Route;
use Aurelia\Router\RouteContext;
use Aurelia\Router\RouteExpression;
use Aurelia\Router\RouterException;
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

    #[Test]
    public function router_redirect_instruction_array_respects_base_path(): void
    {
        $r = self::au(['basePath' => '/app'])->handle(new Request('GET', '/app/redir-api-arr'));
        $this->assertSame(302, $r->status);
        $this->assertSame('/app/users/7', $r->headers['Location']);
    }

    #[Test]
    public function response_context_headers_survive_redirect(): void
    {
        // cookies/headers set before Router::redirect() are preserved
        // on the 302 response alongside Location
        $r = self::au()->handle(new Request('GET', '/red-cookie'));
        $this->assertSame(302, $r->status);
        $this->assertSame('/new/7', $r->headers['Location']);
        $cookies = (array) ($r->headers['Set-Cookie'] ?? []);
        $this->assertCount(1, $cookies);
        $this->assertStringContainsString('sess=abc', $cookies[0]);
        $this->assertSame('no-store', $r->header('Cache-Control'));
    }

    #[Test]
    public function can_load_instruction_array_respects_base_path(): void
    {
        $r = self::au(['basePath' => '/app'])->handle(new Request('GET', '/app/redir-arr'));
        $this->assertSame(302, $r->status);
        $this->assertSame('/app/users/7', $r->headers['Location']);
    }

    #[Test]
    public function circular_redirect_to_throws_router_exception(): void
    {
        $au = new Aurelia();
        $au->register(RouterConfiguration::class);
        $au->app(LoopApp::class, '<!doctype html><html><head><title></title></head><body><loop-app></loop-app></body></html>');
        $this->expectException(RouterException::class);
        $au->handle(new Request('GET', '/la'));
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

    #[Test]
    public function use_href_false_leaves_plain_anchors_untouched(): void
    {
        // RouterOptions resolves through ancestor containers — the
        // routed page's node container must see useHref: false, and a
        // disabled href attr restores the literal value instead of
        // rewriting or dropping it
        $r = self::au(['useHref' => false])->handle(new Request('GET', '/links'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<a href="about">go</a>', $r->body);
        $this->assertStringContainsString('<a target="_blank" href="about">new</a>', $r->body);
        $this->assertStringContainsString('<link rel="stylesheet" href="app.css">', $r->body);
        $this->assertStringNotContainsString('href="/about"', $r->body);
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

    // --------------------------------------------------- load hooks

    #[Test]
    public function canLoad_and_loading_run_top_down_before_any_rendering(): void
    {
        LoadLog::$log = [];
        $r = self::auRoot(LoApp::class, 'lo-app')->handle(new Request('GET', '/lo-parent/7/lo-child/9'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('P7', $r->body);
        $this->assertStringContainsString('C9', $r->body);
        // Aurelia order: all canLoad top-down, then all loading top-down,
        // then render — bindings never interleave with load hooks
        $this->assertSame(
            ['canLoad:p', 'canLoad:c', 'loading:p', 'loading:c'],
            array_slice(LoadLog::$log, 0, 4),
        );
        $this->assertGreaterThan(
            array_search('loading:c', LoadLog::$log, true),
            array_search('binding:p', LoadLog::$log, true),
        );
        $this->assertGreaterThan(
            array_search('binding:p', LoadLog::$log, true),
            array_search('binding:c', LoadLog::$log, true),
        );
    }

    #[Test]
    public function loading_state_is_visible_above_the_viewport(): void
    {
        // a page's loading() runs before any markup renders, so the
        // app layout's bindings above <au-viewport> see the change
        $au = new Aurelia();
        $au->register(RouterConfiguration::class, MsgSvc::class);
        $au->app(MsgApp::class, '<!doctype html><html><body><msg-app></msg-app></body></html>');
        $r = $au->handle(new Request('GET', '/msg'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('MSG:set-by-loading|<au-viewport><s>msg</s></au-viewport>', $r->body);
    }

    #[Test]
    public function child_can_load_false_denies_before_any_loading_runs(): void
    {
        LoadLog::$log = [];
        $r = self::auRoot(DcApp::class, 'dc-app')->handle(new Request('GET', '/dc-parent/x'));
        $this->assertSame(403, $r->status);
        $this->assertSame(['canLoad:p', 'canLoad:c'], LoadLog::$log);
    }

    #[Test]
    public function loading_redirect_returns_302_without_rendering(): void
    {
        $r = self::auRoot(RlApp::class, 'rl-app')->handle(new Request('GET', '/rl'));
        $this->assertSame(302, $r->status);
        $this->assertSame('/new/7', $r->headers['Location']);
        $this->assertSame('', $r->body);
    }

    #[Test]
    public function load_hooks_run_once_per_request(): void
    {
        CountedPage::$loadingCount = 0;
        $r = self::auRoot(CountedApp::class, 'counted-app')->handle(new Request('GET', '/counted'));
        $this->assertSame(200, $r->status);
        $this->assertSame(1, CountedPage::$loadingCount);
    }

    #[Test]
    public function sequential_handles_run_hooks_fresh_each_time(): void
    {
        CountedPage::$loadingCount = 0;
        CountedPage::$ctorCount = 0;
        $au = self::auRoot(CountedApp::class, 'counted-app');
        $r1 = $au->handle(new Request('GET', '/counted'));
        $this->assertSame(200, $r1->status);
        $r2 = $au->handle(new Request('GET', '/counted'));
        $this->assertSame(200, $r2->status);
        $this->assertStringContainsString('<s>counted</s>', $r2->body);
        // each request constructs + hooks a fresh view model
        $this->assertSame(2, CountedPage::$loadingCount);
        $this->assertSame(2, CountedPage::$ctorCount);
    }

    #[Test]
    public function prepared_view_model_is_constructed_once_and_reused(): void
    {
        PrepCtorPage::$ctorCount = 0;
        $r = self::auRoot(PrepCtorApp::class, 'prep-ctor-app')->handle(new Request('GET', '/prep'));
        $this->assertSame(200, $r->status);
        $this->assertSame(1, PrepCtorPage::$ctorCount);
        $this->assertStringContainsString('prep', $r->body);
    }

    #[Test]
    public function vm_injecting_controller_gets_the_rendering_controller(): void
    {
        CtrlPage::$sameVm = '';
        $r = self::auRoot(CtrlApp::class, 'ctrl-app')->handle(new Request('GET', '/ctrl'));
        $this->assertSame(200, $r->status);
        $this->assertSame('same', CtrlPage::$sameVm);
        $this->assertStringContainsString('<s>ctrl same</s>', $r->body);
    }

    #[Test]
    public function lifecycle_hook_instances_are_shared_between_canLoad_and_binding(): void
    {
        SharedHook::$ids = [];
        $au = new Aurelia();
        $au->register(RouterConfiguration::class, SharedHook::class);
        $au->app(HookIdApp::class, '<!doctype html><html><body><hook-id-app></hook-id-app></body></html>');
        $r = $au->handle(new Request('GET', '/hid'));
        $this->assertSame(200, $r->status);
        $this->assertNotEmpty(SharedHook::$ids['canLoad'] ?? []);
        $this->assertNotEmpty(SharedHook::$ids['binding'] ?? []);
        // binding fires per controller; the page's own binding (the last
        // one) must see the same hook instance that ran its canLoad
        $this->assertSame(
            SharedHook::$ids['canLoad'][0],
            SharedHook::$ids['binding'][array_key_last(SharedHook::$ids['binding'])],
        );
    }

    #[Test]
    public function dom_injecting_page_keeps_render_time_hooks_and_blocks_child_prepare(): void
    {
        LoadLog::$log = [];
        $r = self::auRoot(DomApp::class, 'dom-app')->handle(new Request('GET', '/dom/in'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<b>IN</b>', $r->body);
        // parent unprepared -> its hooks ran at render before its own
        // binding; children of an unprepared node stay render-time too
        $this->assertSame(['loading:p', 'binding:p', 'loading:c'], LoadLog::$log);
    }

    #[Test]
    public function viewport_default_keeps_render_time_hooks(): void
    {
        LoadLog::$log = [];
        $r = self::auRoot(DefHostApp::class, 'def-host-app')->handle(new Request('GET', '/def'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<i>IN</i>', $r->body);
        // the default node is created inside resolveViewport at render
        // time — after the host's own binding ran
        $this->assertSame(['binding:host', 'loading:inner'], LoadLog::$log);
    }

    // ------------------------------------------------- route expression

    #[Test]
    public function route_expression_cache_is_bounded_and_params_are_per_call(): void
    {
        // > 512 distinct paths must not exhaust or corrupt the AST
        // cache, and same-path parses keep their own params/fragment
        for ($i = 0; $i < 600; $i++) {
            $e = RouteExpression::parse("p{$i}");
            $this->assertSame("p{$i}", $e->toInstructions()[0]->component);
        }
        $a = RouteExpression::parse('users/:id', ['q' => '1'], 'f1');
        $b = RouteExpression::parse('users/:id', ['q' => '2'], 'f2');
        $this->assertSame(['q' => '1'], $a->queryParams);
        $this->assertSame(['q' => '2'], $b->queryParams);
        $this->assertSame('f1', $a->fragment);
        $this->assertSame('f2', $b->fragment);
    }
}

// ================================================================ fixtures

#[CustomElement(name: 'home-page', template: '<h1>home</h1><nav><a load="users/9">u</a><a load="route: /ctx; params.bind: {a: 7}">c</a><a href="users/5">u5</a><a href="#frag">f</a><a href="/abs">abs</a><a href="http://x.io">x</a></nav>')]
#[Route(path: '', title: 'Home', nav: true, id: 'home')]
final class HomePage
{
}

#[CustomElement(name: 'user-page', template: '<h1>user ${id}</h1>')]
#[Route(path: 'users/:id', title: 'User', id: 'user')]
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

#[CustomElement(name: 'link-page', template: '<a href="about">go</a><a href="https://x.io">x</a><a href="about" target="_blank">new</a><link rel="stylesheet" href="app.css">')]
#[Route(path: 'links')]
final class LinkPage
{
}

#[CustomElement(name: 'arr-redir', template: '<s>arr</s>')]
#[Route(path: 'redir-arr')]
final class ArrRedirPage
{
    /** @param array<string,string> $p */
    public function canLoad(array $p): mixed
    {
        // instruction array -> handleGuardResult -> generateUrl
        return ['component' => 'user', 'params' => ['id' => 7]];
    }
}

#[CustomElement(name: 'redir-cookie', template: '<s>rc</s>')]
#[Route(path: 'red-cookie')]
final class RedirCookiePage
{
    public function __construct(
        private readonly Router $router,
        private readonly ResponseContext $response,
    ) {
    }

    /** @param array<string,string> $p */
    public function canLoad(array $p): mixed
    {
        $this->response->cookie('sess', 'abc')->header('Cache-Control', 'no-store');
        $this->router->redirect('/new/7');
    }
}

#[CustomElement(name: 'api-arr-redir', template: '<s>api2</s>')]
#[Route(path: 'redir-api-arr')]
final class ApiArrRedirPage
{
    public function __construct(private readonly Router $router)
    {
    }

    /** @param array<string,string> $p */
    public function canLoad(array $p): mixed
    {
        $this->router->redirect(['component' => 'user', 'params' => ['id' => 7]]);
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
    LinkPage::class,
    ArrRedirPage::class,
    ApiArrRedirPage::class,
    RedirCookiePage::class,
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

// ------------------------------------------ load-hook ordering fixtures

final class LoadLog
{
    /** @var list<string> */
    public static array $log = [];
}

#[CustomElement(name: 'lo-child-page', template: '<b>C${x}</b>')]
final class LoChildPage
{
    public string $x = '';
    public function canLoad(array $p): bool { LoadLog::$log[] = 'canLoad:c'; return true; }
    public function loading(array $p): void { LoadLog::$log[] = 'loading:c'; $this->x = $p['x'] ?? ''; }
    public function binding(): void { LoadLog::$log[] = 'binding:c'; }
}

#[CustomElement(name: 'lo-parent-page', template: '<p>P${id}|<au-viewport></au-viewport></p>')]
#[Route(path: 'lo-parent/:id', routes: [
    ['path' => 'lo-child/:x', 'component' => LoChildPage::class],
])]
final class LoParentPage
{
    public string $id = '';
    public function canLoad(array $p): bool { LoadLog::$log[] = 'canLoad:p'; return true; }
    public function loading(array $p): void { LoadLog::$log[] = 'loading:p'; $this->id = $p['id'] ?? ''; }
    public function binding(): void { LoadLog::$log[] = 'binding:p'; }
}

#[CustomElement(name: 'lo-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [LoParentPage::class])]
final class LoApp
{
}

final class MsgSvc
{
    public string $msg = 'initial';
}

#[CustomElement(name: 'msg-page', template: '<s>msg</s>')]
#[Route(path: 'msg')]
final class MsgPage
{
    public function __construct(private readonly MsgSvc $svc)
    {
    }

    public function loading(array $p): void
    {
        $this->svc->msg = 'set-by-loading';
    }
}

#[CustomElement(name: 'msg-app', template: 'MSG:${svc.msg}|<au-viewport></au-viewport>')]
#[Route(routes: [
    ['path' => '', 'component' => HomePage::class],
    MsgPage::class,
])]
final class MsgApp
{
    public function __construct(public readonly MsgSvc $svc)
    {
    }
}

#[CustomElement(name: 'dc-deny-page', template: '<s>deny</s>')]
final class DcDenyPage
{
    public function canLoad(array $p): bool { LoadLog::$log[] = 'canLoad:c'; return false; }
}

#[CustomElement(name: 'dc-parent-page', template: '<p>P<au-viewport></au-viewport></p>')]
#[Route(path: 'dc-parent', routes: [
    ['path' => 'x', 'component' => DcDenyPage::class],
])]
final class DcParentPage
{
    public function canLoad(array $p): bool { LoadLog::$log[] = 'canLoad:p'; return true; }
    public function loading(array $p): void { LoadLog::$log[] = 'loading:p'; }
}

#[CustomElement(name: 'dc-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [DcParentPage::class])]
final class DcApp
{
}

#[CustomElement(name: 'rl-page', template: '<s>rl</s>')]
#[Route(path: 'rl')]
final class RlPage
{
    public function __construct(private readonly Router $router)
    {
    }

    public function loading(array $p): void
    {
        $this->router->redirect('/new/7');
    }
}

#[CustomElement(name: 'rl-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [RlPage::class])]
final class RlApp
{
}

#[CustomElement(name: 'counted-page', template: '<s>counted</s>')]
#[Route(path: 'counted')]
final class CountedPage
{
    public static int $loadingCount = 0;
    public static int $ctorCount = 0;

    public function __construct()
    {
        self::$ctorCount++;
    }

    public function loading(array $p): void
    {
        self::$loadingCount++;
    }
}

#[CustomElement(name: 'counted-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [CountedPage::class])]
final class CountedApp
{
}

#[CustomElement(name: 'prep-ctor-page', template: '<s>prep</s>')]
#[Route(path: 'prep')]
final class PrepCtorPage
{
    public static int $ctorCount = 0;

    public function __construct()
    {
        self::$ctorCount++;
    }

    public function loading(array $p): void
    {
    }
}

#[CustomElement(name: 'prep-ctor-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [PrepCtorPage::class])]
final class PrepCtorApp
{
}

#[CustomElement(name: 'ctrl-page', template: '<s>ctrl ${note}</s>')]
#[Route(path: 'ctrl')]
final class CtrlPage
{
    public static string $sameVm = '';
    public string $note = 'none';

    public function __construct(private readonly \Aurelia\RuntimeHtml\Controller $ctrl)
    {
    }

    public function loading(array $p): void
    {
        self::$sameVm = $this->ctrl->viewModel === $this ? 'same' : 'diff';
        $this->note = self::$sameVm;
    }
}

#[CustomElement(name: 'ctrl-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [CtrlPage::class])]
final class CtrlApp
{
}

#[LifecycleHooks]
final class SharedHook
{
    /** @var array<string, list<int>> */
    public static array $ids = [];

    public function canLoad(object $vm, array $p): bool
    {
        self::$ids['canLoad'][] = spl_object_id($this);
        return true;
    }

    public function binding(object $vm): void
    {
        self::$ids['binding'][] = spl_object_id($this);
    }
}

#[CustomElement(name: 'hid-page', template: '<s>hid</s>')]
#[Route(path: 'hid')]
final class HidPage
{
}

#[CustomElement(name: 'hook-id-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [HidPage::class])]
final class HookIdApp
{
}

#[CustomElement(name: 'dom-inner-page', template: '<b>IN</b>')]
final class DomInnerPage
{
    public function loading(array $p): void { LoadLog::$log[] = 'loading:c'; }
}

#[CustomElement(name: 'dom-parent-page', template: '<p>D<au-viewport></au-viewport></p>')]
#[Route(path: 'dom', routes: [
    ['path' => 'in', 'component' => DomInnerPage::class],
])]
final class DomParentPage
{
    public function __construct(private readonly ?\Dom\Element $el = null)
    {
    }

    public function loading(array $p): void { LoadLog::$log[] = 'loading:p'; }
    public function binding(): void { LoadLog::$log[] = 'binding:p'; }
}

#[CustomElement(name: 'dom-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [DomParentPage::class])]
final class DomApp
{
}

#[CustomElement(name: 'def-inner-page', template: '<i>IN</i>')]
final class DefInnerPage
{
    public function loading(array $p): void { LoadLog::$log[] = 'loading:inner'; }
}

#[CustomElement(name: 'def-host-page', template: '<au-viewport default="inner"></au-viewport>')]
#[Route(path: 'def', routes: [
    ['path' => 'inner', 'component' => DefInnerPage::class],
])]
final class DefHostPage
{
    public function binding(): void { LoadLog::$log[] = 'binding:host'; }
}

#[CustomElement(name: 'def-host-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [DefHostPage::class])]
final class DefHostApp
{
}

// ------------------------------------------------- redirect-loop fixture

#[CustomElement(name: 'loop-app', template: '<au-viewport></au-viewport>')]
#[Route(routes: [
    ['path' => 'la', 'redirectTo' => 'lb'],
    ['path' => 'lb', 'redirectTo' => 'la'],
])]
final class LoopApp
{
}
