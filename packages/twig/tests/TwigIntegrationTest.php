<?php

declare(strict_types=1);

namespace Aurelia\Twig\Tests;

use Aurelia\I18n\I18nConfiguration;
use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Request;
use Aurelia\Router\Route;
use Aurelia\Router\RouterConfiguration;
use Aurelia\State\StateDefaultConfiguration;
use Aurelia\Testing\Fixture;
use Aurelia\Twig\TwigConfiguration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Integration: router helpers, au-viewport, au-compose, i18n, state,
 * validation errors(), dialog, request isolation.
 */
final class TwigIntegrationTest extends TestCase
{
    private static function routedAu(): Aurelia
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::create(), RouterConfiguration::class);
        $au->register(RoutedHome::class, RoutedUserPage::class, TwigRoutedApp::class);
        $au->app(TwigRoutedApp::class, '<!doctype html><html><body><twig-routed-app></twig-routed-app></body></html>');
        return $au;
    }

    // ---------------------------------------------------------------
    // router

    #[Test]
    public function auViewportRendersRoutedComponent(): void
    {
        $r = self::routedAu()->handle(new Request('GET', '/'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('<au-viewport><h1>twig home</h1>', $r->body);
    }

    #[Test]
    public function pathAndIsActiveFunctions(): void
    {
        $r = self::routedAu()->handle(new Request('GET', '/'));
        $this->assertStringContainsString('href="/users/3"', $r->body);
        $this->assertStringContainsString('ACTIVE', $r->body);
    }

    #[Test]
    public function pathUsesDocumentBasePath(): void
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::create(), RouterConfiguration::class);
        $au->register(RoutedHome::class, RoutedUserPage::class, TwigRoutedApp::class);
        $au->app(TwigRoutedApp::class, '<!doctype html><html><head><base href="/app/"></head><body><twig-routed-app></twig-routed-app></body></html>');
        $r = $au->handle(new Request('GET', '/app/'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('href="/app/users/3"', $r->body);
        // is_active still works under a non-root base path
        $this->assertStringContainsString('ACTIVE', $r->body);
    }

    #[Test]
    public function pathReturnsNullForUngeneratableInstruction(): void
    {
        // component-class instruction matching a route but missing the
        // required :id param -> RouterException -> null
        $au = new Aurelia();
        $au->register(TwigConfiguration::create(), RouterConfiguration::class);
        $au->register(RoutedHome::class, RoutedUserPage::class, TwigNullPathApp::class);
        $au->app(TwigNullPathApp::class, '<!doctype html><html><body><twig-nullpath-app></twig-nullpath-app></body></html>');
        $r = $au->handle(new Request('GET', '/'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('P:NULL', $r->body);
        $this->assertStringContainsString('A:N', $r->body);
    }

    #[Test]
    public function nonRouterErrorsPropagateFromPath(): void
    {
        // an object where a scalar param is expected throws inside
        // generateUrl — not a RouterException, so it must not be
        // swallowed into null
        $au = new Aurelia();
        $au->register(TwigConfiguration::create(), RouterConfiguration::class);
        $au->register(RoutedHome::class, RoutedUserPage::class, TwigObjParamApp::class);
        $au->app(TwigObjParamApp::class, '<!doctype html><html><body><twig-objparam-app></twig-objparam-app></body></html>');
        try {
            $au->handle(new Request('GET', '/'));
            $this->fail('expected the error to propagate');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('could not be converted to string', $e->getMessage());
        }
    }

    #[Test]
    public function viewportRendersRoutedParamPage(): void
    {
        $r = self::routedAu()->handle(new Request('GET', '/users/7'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('user 7', $r->body);
    }

    #[Test]
    public function redirectControlFlowPassesThrough(): void
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::create(), RouterConfiguration::class);
        $au->register(RedirectApp::class);
        $au->app(RedirectApp::class, '<!doctype html><html><body><twig-redir></twig-redir></body></html>');
        $r = $au->handle(new Request('GET', '/go'));
        $this->assertSame(302, $r->status);
        $this->assertSame('/target', $r->headers['Location'] ?? null);
    }

    #[Test]
    public function loadingEffectsAreVisibleAboveViewport(): void
    {
        // a page's loading() runs before any markup renders — the twig
        // layout's markup above <au-viewport /> sees state and service
        // changes the page makes
        TwigSharedMsg::$log = [];
        $au = new Aurelia();
        $au->register(
            TwigConfiguration::create(),
            RouterConfiguration::class,
            StateDefaultConfiguration::init(['cartCount' => 0], static function (array $s, mixed $action): array {
                if ($action === 'add') {
                    $s['cartCount']++;
                }
                return $s;
            }),
            TwigSharedMsg::class,
        );
        $au->register(RoutedHome::class, TwigLoadPage::class, TwigOrderApp::class);
        $au->app(TwigOrderApp::class, '<!doctype html><html><body><twig-order-app></twig-order-app></body></html>');
        $r = $au->handle(new Request('GET', '/users', ['add' => '1']));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('MSG:set-by-loading', $r->body);
        $this->assertStringContainsString('CART:1', $r->body);
        $this->assertSame(['canLoad', 'loading', 'binding'], TwigSharedMsg::$log);
    }

    #[Test]
    public function loadingSetLocaleIsVisibleAboveViewportTwig(): void
    {
        // a page's loading() resolves I18N on its node container and
        // sets the locale — the twig layout's |t above <au-viewport />
        // must see that same request-scoped instance
        $au = self::i18nAu(TwigI18nApp::class, 'twig-i18n-app', TwigI18nPage::class);
        $de = $au->handle(new Request('GET', '/i18n', ['lng' => 'de']));
        $this->assertSame(200, $de->status);
        $this->assertStringContainsString('<h1>Hallo!</h1>', $de->body);
        // sequential requests re-negotiate — no locale leaks across requests
        $en = $au->handle(new Request('GET', '/i18n'));
        $this->assertStringContainsString('<h1>Hello!</h1>', $en->body);
    }

    #[Test]
    public function loadingSetLocaleIsVisibleAboveViewportHtml(): void
    {
        // same guarantee for an .html layout: the t attribute above the
        // viewport reads the I18N the page's loading() configured
        $au = self::i18nAu(HtmlI18nApp::class, 'html-i18n-app', HtmlI18nPage::class);
        $de = $au->handle(new Request('GET', '/i18n', ['lng' => 'de']));
        $this->assertSame(200, $de->status);
        $this->assertStringContainsString('<h1>Hallo!</h1>', $de->body);
        $en = $au->handle(new Request('GET', '/i18n'));
        $this->assertStringContainsString('<h1>Hello!</h1>', $en->body);
    }

    private static function i18nAu(string $rootClass, string $element, string $pageClass): Aurelia
    {
        $au = new Aurelia();
        $au->register(
            TwigConfiguration::create(),
            RouterConfiguration::class,
            I18nConfiguration::customize(static function ($o): void {
                $o->lng = 'en';
                $o->fallbackLng = 'en';
                $o->resources = [
                    'en' => ['translation' => ['hello' => 'Hello!']],
                    'de' => ['translation' => ['hello' => 'Hallo!']],
                ];
            }),
        );
        $au->register($pageClass, $rootClass);
        $au->app($rootClass, "<!doctype html><html><body><{$element}></{$element}></body></html>");
        return $au;
    }

    #[Test]
    public function preparedTwigPageVmIsConstructedOnce(): void
    {
        TwigLoadPage::$ctorCount = 0;
        TwigSharedMsg::$log = [];
        $au = new Aurelia();
        $au->register(TwigConfiguration::create(), RouterConfiguration::class, TwigSharedMsg::class);
        $au->register(RoutedHome::class, TwigLoadPage::class, TwigOrderApp::class);
        $au->app(TwigOrderApp::class, '<!doctype html><html><body><twig-order-app></twig-order-app></body></html>');
        $r = $au->handle(new Request('GET', '/users'));
        $this->assertSame(200, $r->status);
        $this->assertSame(1, TwigLoadPage::$ctorCount);
    }

    // ---------------------------------------------------------------
    // au-compose

    #[Test]
    public function auComposeRendersComponentWithModel(): void
    {
        $f = Fixture::twig(
            '<au-compose :component="comp" :model="m" />',
            ['comp' => ComposeTarget::class, 'm' => ['id' => 9]],
            [ComposeTarget::class],
        );
        $this->assertSame('<compose-target><u>model 9</u></compose-target>', $f->html());
    }

    #[Test]
    public function auComposeByElementName(): void
    {
        $f = Fixture::twig(
            '<au-compose component="compose-target" :model="m" />',
            ['m' => ['id' => 2]],
            [ComposeTarget::class],
        );
        $this->assertSame('<compose-target><u>model 2</u></compose-target>', $f->html());
    }

    // ---------------------------------------------------------------
    // i18n

    #[Test]
    public function tFilterTranslates(): void
    {
        $f = Fixture::twig(
            '{{ "welcome"|t }}',
            [],
            [I18nConfiguration::customize(static function ($o): void {
                $o->lng = 'de';
                $o->resources = ['de' => ['translation' => ['welcome' => 'Willkommen']]];
            })],
        );
        $this->assertSame('Willkommen', $f->html());
    }

    // ---------------------------------------------------------------
    // state

    #[Test]
    public function stateFunctionReadsStore(): void
    {
        $f = Fixture::twig(
            '{{ state().cart|join(",") }}',
            [],
            [StateDefaultConfiguration::init(['cart' => ['a', 'b']])],
        );
        $this->assertSame('a,b', $f->html());
    }

    #[Test]
    public function pathAppendsParamsToLiteralPaths(): void
    {
        $f = Fixture::twig(
            '{{ path("/users", {page: 2}) }}|{{ path("/users?sort=asc#top", {page: 2}) }}',
            [],
            [RouterConfiguration::class],
        );
        $this->assertSame('/users?page=2|/users?sort=asc&amp;page=2#top', $f->html());
    }

    #[Test]
    public function customizeReplacesTheAutoRegisteredEnvironment(): void
    {
        // Aurelia\Aurelia registers TwigConfiguration::create() itself;
        // a later customize() must replace the Environment resolver —
        // even after it has already been resolved once
        $au = new \Aurelia\Aurelia();
        $this->assertFalse($au->container()->get(\Twig\Environment::class)->isDebug());
        $au->register(TwigConfiguration::customize(static function (\Aurelia\Twig\TwigOptions $o): void {
            $o->debug = true;
        }));
        $this->assertTrue($au->container()->get(\Twig\Environment::class)->isDebug());
    }

    // ---------------------------------------------------------------
    // validation

    #[Test]
    public function errorsFiltersByPropertyStringArgument(): void
    {
        // errors('email') is a property-only filter
        $f = Fixture::twig(
            '{% for e in errors("email") %}[{{ e }}]{% endfor %}',
            new ValidatingEmailVm(),
            [\Aurelia\ValidationHtml\ValidationHtmlConfiguration::class],
        );
        $this->assertSame('[Email bad.]', $f->html());
    }

    #[Test]
    public function errorsFunctionReadsValidationResults(): void
    {
        $f = Fixture::twig('{% for e in errors() %}[{{ e }}]{% endfor %}', [], [\Aurelia\ValidationHtml\ValidationHtmlConfiguration::class]);
        // run validation manually so results exist
        $vc = $f->aurelia->container->get(\Aurelia\ValidationHtml\ValidationController::class);
        $obj = new \stdClass();
        $vc->addError('Name is required.', $obj, 'name');
        // the fixture's template already rendered — re-check via a fresh render path:
        // errors() reads the request's controller at render time, so use a component that validates in binding
        $f2 = Fixture::twig(
            '{% for e in errors() %}[{{ e }}]{% endfor %}',
            new ValidatingVm(),
            [\Aurelia\ValidationHtml\ValidationHtmlConfiguration::class],
        );
        $this->assertSame('[Bad field.]', $f2->html());
    }

    // ---------------------------------------------------------------
    // dialog

    #[Test]
    public function twigDialogComponentRendersNativeDialog(): void
    {
        $au = new Aurelia();
        $au->register(
            TwigConfiguration::create(),
            RouterConfiguration::class,
            \Aurelia\Dialog\DialogConfiguration::customize(),
        );
        $au->register(TwigDialogApp::class, TwigItemsPage::class, TwigConfirmDialog::class);
        $au->app(TwigDialogApp::class, '<!doctype html><html><body><twig-dialog-app></twig-dialog-app></body></html>');
        $r = $au->handle(new Request('GET', '/items/4', ['confirm' => 'delete']));
        $this->assertSame(200, $r->status);
        $this->assertMatchesRegularExpression('/<dialog open/', $r->body);
        $this->assertStringContainsString('Delete item-4?', $r->body);
    }

    // ---------------------------------------------------------------
    // request isolation

    #[Test]
    public function twoRequestsSeeOwnState(): void
    {
        $au = self::routedAu();
        $r1 = $au->handle(new Request('GET', '/users/1'));
        $r2 = $au->handle(new Request('GET', '/users/2'));
        $this->assertStringContainsString('user 1', $r1->body);
        $this->assertStringContainsString('user 2', $r2->body);
        $this->assertStringNotContainsString('user 2', $r1->body);
    }
}

#[Route(routes: [
    RoutedHome::class,
    RoutedUserPage::class,
])]
#[CustomElement(name: 'twig-routed-app', viewEngine: 'twig', template: '<au-viewport /><nav><a href="{{ path("user-detail", {id: 3}) }}">u</a>{% if is_active("home") %}ACTIVE{% endif %}</nav>')]
final class TwigRoutedApp
{
}

#[Route(path: '', id: 'home')]
#[CustomElement(name: 'routed-home', viewEngine: 'twig', template: '<h1>twig home</h1>')]
final class RoutedHome
{
}

#[Route(path: 'users/:id', id: 'user-detail')]
#[CustomElement(name: 'routed-user-page', viewEngine: 'twig', template: '<h1>user {{ params.id }}</h1>')]
final class RoutedUserPage
{
    public array $params = [];

    public function loading(array $params): void
    {
        $this->params = $params;
    }
}

#[Route(routes: [
    RoutedHome::class,
    RoutedUserPage::class,
])]
#[CustomElement(name: 'twig-nullpath-app', viewEngine: 'twig', template: 'P:{{ path(cls) ?? "NULL" }}|A:{{ is_active(cls) ? "Y" : "N" }}')]
final class TwigNullPathApp
{
    public string $cls = RoutedUserPage::class;
}

#[Route(routes: [
    RoutedHome::class,
    RoutedUserPage::class,
])]
#[CustomElement(name: 'twig-objparam-app', viewEngine: 'twig', template: '{{ path("user-detail", {id: this}) }}')]
final class TwigObjParamApp
{
}

final class TwigSharedMsg
{
    public string $msg = 'initial';
    /** @var list<string> */
    public static array $log = [];
}

#[Route(path: 'users')]
#[CustomElement(name: 'twig-load-page', viewEngine: 'twig', template: '<h1>users</h1>')]
final class TwigLoadPage
{
    public static int $ctorCount = 0;

    public function __construct(
        private readonly TwigSharedMsg $svc,
        private readonly Request $request,
        private readonly ?\Aurelia\State\Store $store = null,
    ) {
        self::$ctorCount++;
    }

    public function canLoad(array $p): bool
    {
        TwigSharedMsg::$log[] = 'canLoad';
        return true;
    }

    public function loading(array $p): void
    {
        TwigSharedMsg::$log[] = 'loading';
        $this->svc->msg = 'set-by-loading';
        if (($this->request->query['add'] ?? '') !== '') {
            $this->store?->dispatch('add');
        }
    }

    public function binding(): void
    {
        TwigSharedMsg::$log[] = 'binding';
    }
}

#[Route(routes: [
    RoutedHome::class,
    TwigLoadPage::class,
])]
#[CustomElement(name: 'twig-order-app', viewEngine: 'twig', template: 'MSG:{{ svc.msg }}|CART:{{ state().cartCount }}|<au-viewport />')]
final class TwigOrderApp
{
    public function __construct(public readonly TwigSharedMsg $svc)
    {
    }
}

#[Route(routes: [
    TwigI18nPage::class,
])]
#[CustomElement(name: 'twig-i18n-app', viewEngine: 'twig', template: '<h1>{{ "hello"|t }}</h1><au-viewport />')]
final class TwigI18nApp
{
}

#[Route(path: 'i18n')]
#[CustomElement(name: 'twig-i18n-page', viewEngine: 'twig', template: '<p>twig page</p>')]
final class TwigI18nPage
{
    public function __construct(
        private readonly \Aurelia\I18n\I18N $i18n,
        private readonly Request $request,
    ) {
    }

    public function loading(): void
    {
        if (($this->request->query['lng'] ?? '') === 'de') {
            $this->i18n->setLocale('de');
        }
    }
}

#[Route(routes: [
    HtmlI18nPage::class,
])]
#[CustomElement(name: 'html-i18n-app', template: '<h1 t="hello"></h1><au-viewport></au-viewport>')]
final class HtmlI18nApp
{
}

#[Route(path: 'i18n')]
#[CustomElement(name: 'html-i18n-page', template: '<p>html page</p>')]
final class HtmlI18nPage
{
    public function __construct(
        private readonly \Aurelia\I18n\I18N $i18n,
        private readonly Request $request,
    ) {
    }

    public function loading(): void
    {
        if (($this->request->query['lng'] ?? '') === 'de') {
            $this->i18n->setLocale('de');
        }
    }
}

#[Route(path: 'go')]
#[CustomElement(name: 'twig-redir', viewEngine: 'twig', template: 'never')]
final class RedirectApp
{
    public function binding(): void
    {
        throw new \Aurelia\Router\RedirectException('/target');
    }
}

#[CustomElement(name: 'compose-target', viewEngine: 'twig', template: '<u>model {{ m.id }}</u>')]
final class ComposeTarget
{
    public array $m = [];

    public function activate(array $model): void
    {
        $this->m = $model;
    }
}

final class ValidatingVm
{
    public function binding(\Aurelia\RuntimeHtml\Controller $ctrl): void
    {
        $ctrl->container?->get(\Aurelia\ValidationHtml\ValidationController::class)->addError('Bad field.', $this, 'field');
    }
}

final class ValidatingEmailVm
{
    public function binding(\Aurelia\RuntimeHtml\Controller $ctrl): void
    {
        $vc = $ctrl->container?->get(\Aurelia\ValidationHtml\ValidationController::class);
        $vc->addError('Email bad.', $this, 'email');
        $vc->addError('Name bad.', $this, 'name');
    }
}

#[Route(routes: [
    ['path' => 'items/:id', 'component' => TwigItemsPage::class],
])]
#[CustomElement(name: 'twig-dialog-app', viewEngine: 'twig', template: '<au-viewport />')]
final class TwigDialogApp
{
}

#[CustomElement(name: 'twig-items-page', viewEngine: 'twig', template: '<p>items {{ id }}</p>')]
final class TwigItemsPage
{
    public mixed $id = null;

    public function __construct(
        private readonly \Aurelia\Dialog\DialogService $dialogs,
        private readonly Request $request,
    ) {
    }

    public function loading(array $params): void
    {
        $this->id = $params['id'] ?? null;
        if (($this->request->query['confirm'] ?? null) === 'delete') {
            $this->dialogs->open(['component' => TwigConfirmDialog::class, 'model' => ['item' => 'item-' . $this->id]]);
        }
    }
}

#[CustomElement(name: 'twig-confirm-dialog', viewEngine: 'twig', template: '<p>Delete {{ item }}?</p><form method="dialog"><button>OK</button></form>')]
final class TwigConfirmDialog
{
    public string $item = '';

    public function activate(array $model): void
    {
        $this->item = $model['item'] ?? '';
    }
}
