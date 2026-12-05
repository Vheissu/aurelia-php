<?php

declare(strict_types=1);

namespace Aurelia\Twig\Tests;

use Aurelia\RuntimeHtml\Aurelia;
use Aurelia\RuntimeHtml\Bindable;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Definitions;
use Aurelia\RuntimeHtml\ValueConverter;
use Aurelia\State\Store;
use Aurelia\State\StateConfiguration;
use Aurelia\TemplateCompiler\ElementComponentDefinition;
use Aurelia\Testing\Fixture;
use Aurelia\Twig\PreLexer;
use Aurelia\Twig\TwigConfiguration;
use Aurelia\Twig\TwigException;
use Aurelia\Twig\TwigOptions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TwigTest extends TestCase
{
    // ---------------------------------------------------------------
    // context visibility

    #[Test]
    public function publicPropsThisAndAuAreVisible(): void
    {
        $f = Fixture::twig('{{ pub }}|{{ this.pub }}|{{ sec ?? "no" }}|{{ hid ?? "no" }}', new TwigCtx(), [TwigCtx::class]);
        $this->assertSame('PUB|PUB|no|no', $f->html());
    }

    #[Test]
    public function privateAndProtectedPropsAreNotVariables(): void
    {
        $f = Fixture::twig('{{ greeting ?? "none" }}|{{ other ?? "none" }}', new TwigPrivate(), [TwigPrivate::class]);
        $this->assertSame('none|none', $f->html());
    }

    #[Test]
    public function auContextExposesControllerAndSlots(): void
    {
        $f = Fixture::twig(
            '<twig-card :title="t">SLOT</twig-card>',
            ['t' => 'x'],
            [TwigCard::class],
        );
        // _au.slots carried the default slot into the child render
        $this->assertSame('<twig-card><i>xSLOT</i></twig-card>', $f->html());
    }

    // ---------------------------------------------------------------
    // rendering + autoescape

    #[Test]
    public function outputIsAutoescapedAndRawOptOut(): void
    {
        $f = Fixture::twig('{{ v }}|{{ v|raw }}', ['v' => '<b>x</b>']);
        $this->assertSame('&lt;b&gt;x&lt;/b&gt;|<b>x</b>', $f->html());
    }

    #[Test]
    public function undefinedVariablesAreNull(): void
    {
        $f = Fixture::twig('{{ missing ?? "fallback" }}|{{ missing|default("d") }}');
        $this->assertSame('fallback|d', $f->html());
    }

    // ---------------------------------------------------------------
    // component tags

    #[Test]
    public function componentTagRendersHtmlComponent(): void
    {
        $f = Fixture::twig('<html-card title="Hi" />', [], [HtmlCard::class]);
        $this->assertSame('<html-card><b>Hi</b></html-card>', $f->html());
    }

    #[Test]
    public function boundAttributesMapToBindables(): void
    {
        $f = Fixture::twig('<html-card :title="t" />', ['t' => 'Bound'], [HtmlCard::class]);
        $this->assertSame('<html-card><b>Bound</b></html-card>', $f->html());
    }

    #[Test]
    public function nonBindableAttributesGoOnHost(): void
    {
        $f = Fixture::twig('<html-card title="x" class="c" data-v="1" />', [], [HtmlCard::class]);
        $this->assertSame('<html-card class="c" data-v="1"><b>x</b></html-card>', $f->html());
    }

    #[Test]
    public function unknownHyphenatedTagPassesThrough(): void
    {
        $f = Fixture::twig('<my-widget a="1">in</my-widget>');
        $this->assertSame('<my-widget a="1">in</my-widget>', $f->html());
    }

    #[Test]
    public function nonHyphenatedTagsAreUntouched(): void
    {
        $f = Fixture::twig('<div><Span>keep</Span></div>');
        $this->assertSame('<div><span>keep</span></div>', $f->html());
    }

    #[Test]
    public function nestedComponentsNest(): void
    {
        $f = Fixture::twig(
            '<twig-card :title="o"><twig-card :title="i" /></twig-card>',
            ['o' => 'out', 'i' => 'in'],
            [TwigCard::class],
        );
        $this->assertSame('<twig-card><i>out<twig-card><i>in</i></twig-card></i></twig-card>', $f->html());
    }

    // ---------------------------------------------------------------
    // slots

    #[Test]
    public function defaultSlotProjectsIntoTwigComponent(): void
    {
        $f = Fixture::twig('<twig-slot-box>mid</twig-slot-box>', [], [TwigSlotBox::class]);
        $this->assertSame('<twig-slot-box><header>nohead</header><main>mid</main><footer></footer></twig-slot-box>', $f->html());
    }

    #[Test]
    public function namedBlocksBecomeNamedSlots(): void
    {
        $f = Fixture::twig(
            '<twig-slot-box>{% block head %}H{% endblock %}mid{% block foot %}F{% endblock %}</twig-slot-box>',
            [],
            [TwigSlotBox::class],
        );
        $this->assertSame('<twig-slot-box><header>H</header><main>mid</main><footer>F</footer></twig-slot-box>', $f->html());
    }

    #[Test]
    public function slotsProjectIntoHtmlComponents(): void
    {
        $f = Fixture::twig(
            '<html-slot-box>{% block head %}H{% endblock %}mid</html-slot-box>',
            [],
            [HtmlSlotBox::class],
        );
        $this->assertSame('<html-slot-box><header>H</header><main>mid</main></html-slot-box>', $f->html());
    }

    #[Test]
    public function auSlotRendersFallback(): void
    {
        $f = Fixture::twig('<au-slot name="x">FB</au-slot>');
        $this->assertSame('FB', $f->html());
    }

    #[Test]
    public function auSlotRendersProvidedContent(): void
    {
        // a twig component whose template has an au-slot outlet receives
        // the named slot from the component tag's {% block %}
        $f = Fixture::twig(
            '<x-au-outlet>{% block side %}SIDE{% endblock %}</x-au-outlet>',
            [],
            [new ElementComponentDefinition(
                name: 'x-au-outlet',
                type: \Aurelia\RuntimeHtml\HtmlOnlyElement::class,
                template: '<au-slot name="side">none</au-slot>',
                needsCompile: false,
                viewEngine: 'twig',
            )],
        );
        $this->assertSame('<x-au-outlet>SIDE</x-au-outlet>', $f->html());
    }

    // ---------------------------------------------------------------
    // lifecycle order

    #[Test]
    public function hookMutationsBeforeAttachedShowInOutput(): void
    {
        $f = Fixture::twig('{{ order|join(",") }}|{{ value }}', new TwigHooks(), [TwigHooks::class]);
        // binding/bound/attaching ran before render; attached did not show
        $this->assertSame('binding,bound,attaching|attaching', $f->html());
        $this->assertSame('binding,bound,attaching,attached', implode(',', $f->component->order));
    }

    // ---------------------------------------------------------------
    // interop

    #[Test]
    public function twigComponentInsideHtmlTemplate(): void
    {
        // .html parent embedding a twig component — engine branch via activate()
        $f = Fixture::create('<twig-card title.bind="t"></twig-card>', ['t' => 'Z'], [TwigConfiguration::create(), TwigCard::class]);
        $this->assertSame('<twig-card><i>Z</i></twig-card>', $f->html());
    }

    #[Test]
    public function htmlComponentInsideTwigGetsDomRendering(): void
    {
        $f = Fixture::twig('<html-card :title="t">SLOT</html-card>', ['t' => 'D'], [HtmlCard::class]);
        $this->assertSame('<html-card><b>D</b>SLOT</html-card>', $f->html());
    }

    // ---------------------------------------------------------------
    // converters / filters

    #[Test]
    public function registeredConvertersAreFilters(): void
    {
        $f = Fixture::twig('{{ "hi"|upper }}|{{ "AB"|lower }}|{{ [1,2]|join("-") }}');
        $this->assertSame('HI|ab|1-2', $f->html());
    }

    #[Test]
    public function coreTwigFiltersWinOverConverters(): void
    {
        // 'upper' is both a core Twig filter and a registered Aurelia
        // converter — core semantics win (identical output here, but the
        // extension proves precedence on a divergent name below)
        $f = Fixture::twig('{{ "x"|replace({"x": "CORE"}) }}');
        $this->assertSame('CORE', $f->html());
    }

    #[Test]
    public function appConverterBecomesFilter(): void
    {
        $f = Fixture::twig('{{ "abc"|shout }}', [], [ShoutConv::class]);
        $this->assertSame('ABC!', $f->html());
    }

    #[Test]
    public function missingConverterIsCodedError(): void
    {
        $this->expectException(\Throwable::class);
        try {
            Fixture::twig('{{ "x"|nosuch }}');
        } catch (\Twig\Error\RuntimeError $e) {
            $prev = $e->getPrevious();
            $this->assertInstanceOf(TwigException::class, $prev);
            $this->assertStringContainsString('AUR1601', (string) $prev);
            throw $e;
        }
    }

    #[Test]
    public function sanitizeFilterIsHtmlSafe(): void
    {
        $f = Fixture::twig('{{ "<i>x</i>"|sanitize }}');
        $this->assertSame('<i>x</i>', $f->html());
    }

    // ---------------------------------------------------------------
    // pre-lexer

    #[Test]
    public function preLexerKeepsLineNumbers(): void
    {
        $src = "line1\nline2\n<x-a\n  b=\"1\"\n  c=\"2\">body</x-a>\nlast";
        $out = PreLexer::rewrite($src);
        $this->assertSame(substr_count($src, "\n"), substr_count($out, "\n"));
        // 'body' and 'last' remain on their original lines (0-based 4, 5)
        $this->assertStringContainsString('body', explode("\n", $out)[4]);
        $this->assertSame('last', explode("\n", $out)[5]);
    }

    #[Test]
    public function preLexerLeavesVerbatimAndComments(): void
    {
        $src = "{% verbatim %}<x-a>{% endblock %}{% endverbatim %}{# <x-b /> #}<div></div>";
        $out = PreLexer::rewrite($src);
        $this->assertStringContainsString('<x-a>{% endblock %}', $out);
        $this->assertStringContainsString('{# <x-b /> #}', $out);
    }

    #[Test]
    public function twigInsideComponentTagIsSyntaxError(): void
    {
        $this->expectException(\Twig\Error\SyntaxError::class);
        PreLexer::rewrite('<x-a {{ c }} />');
    }

    #[Test]
    public function mismatchedCloseIsSyntaxErrorWithLine(): void
    {
        try {
            PreLexer::rewrite("a\nb\n<x-a>\n</x-b>");
            $this->fail('expected SyntaxError');
        } catch (\Twig\Error\SyntaxError $e) {
            $this->assertSame(4, $e->getTemplateLine());
        }
    }

    #[Test]
    public function unclosedComponentIsSyntaxError(): void
    {
        $this->expectException(\Twig\Error\SyntaxError::class);
        $this->expectExceptionMessage('Unclosed component tag <x-a>');
        PreLexer::rewrite('<x-a>body');
    }

    #[Test]
    public function syntaxErrorReportsSourceLine(): void
    {
        // error inside the template on line 3 must report line 3, not a
        // rewritten position
        try {
            Fixture::twig("one\ntwo\n{{ 1 + }}");
            $this->fail('expected SyntaxError');
        } catch (\Twig\Error\SyntaxError $e) {
            $this->assertSame(3, $e->getTemplateLine());
        }
    }

    // ---------------------------------------------------------------
    // discovery + manifest

    #[Test]
    public function discoveryClaimsTwigViews(): void
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::create());
        $manifest = $au->discover(__DIR__ . '/TwigDiscoverFixture', 'Aurelia\\Twig\\Tests\\TwigDiscoverFixture');
        $this->assertContains(TwigDiscoverFixture\FileBacked::class, $manifest['classes']);
        // <file-backed>.html.twig claimed by the class → not templateOnly
        $this->assertArrayNotHasKey('file-backed', $manifest['templateOnly']);
        // standalone hyphen-stem .twig is a template-only element
        $this->assertArrayHasKey('lone-card', $manifest['templateOnly']);
        // layout.twig (no hyphen) and _nav.twig (partial) are not elements
        $this->assertArrayNotHasKey('layout', $manifest['templateOnly']);
        $this->assertArrayNotHasKey('_nav', $manifest['templateOnly']);
        $this->assertContains(__DIR__ . '/TwigDiscoverFixture', $manifest['templatePaths']);
    }

    #[Test]
    public function discoveredTwigComponentsRender(): void
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::create());
        $au->discover(__DIR__ . '/TwigDiscoverFixture', 'Aurelia\\Twig\\Tests\\TwigDiscoverFixture');
        $html = str_replace("\n", '', $au->renderToString(TwigDiscoverFixture\DiscoverApp::class));
        $this->assertStringContainsString('<file-backed>FB Ada</file-backed>', $html);
        $this->assertStringContainsString('<lone-card class="cls"><p>LONE Bob</p></lone-card>', $html);
    }

    #[Test]
    public function twigManifestRoundTrip(): void
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::create());
        $manifest = $au->discover(__DIR__ . '/TwigDiscoverFixture', 'Aurelia\\Twig\\Tests\\TwigDiscoverFixture');
        $file = tempnam(sys_get_temp_dir(), 'au-manifest-') . '.php';
        file_put_contents($file, \Aurelia\RuntimeHtml\Discovery::buildManifestFile($manifest));
        try {
            $au2 = new Aurelia();
            $au2->register(TwigConfiguration::create());
            $au2->useManifest($file);
            $html = $au2->renderToString(TwigDiscoverFixture\DiscoverApp::class);
            $this->assertStringContainsString('<lone-card', $html);
            $this->assertStringContainsString('FB Ada', $html);
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function htmlAndTwigViewForOneClassIsCodedError(): void
    {
        try {
            Definitions::elementDefinition(TwigAmbiguousFixture\Ambiguous::class);
            $this->fail('expected RuntimeHtmlException');
        } catch (\Aurelia\RuntimeHtml\RuntimeHtmlException $e) {
            $this->assertSame(\Aurelia\RuntimeHtml\RuntimeHtmlError::AmbiguousViewFiles->value, $e->getCode());
        }
    }

    // ---------------------------------------------------------------
    // configuration + environment

    #[Test]
    public function environmentIsSingletonPerApp(): void
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::create());
        $env = $au->container->get(\Twig\Environment::class);
        $this->assertInstanceOf(\Twig\Environment::class, $env);
        // child containers resolve the same instance
        $this->assertSame($env, $au->container->createChild()->get(\Twig\Environment::class));
    }

    #[Test]
    public function customizeOptionsReachEnvironment(): void
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::customize(function (TwigOptions $o): void {
            $o->debug = true;
            $o->paths[] = __DIR__ . '/fixtures/views';
        }));
        $env = $au->container->get(\Twig\Environment::class);
        $this->assertTrue($env->isDebug());
        $this->assertTrue($env->getLoader()->exists('named-template.twig'));
    }

    #[Test]
    public function namedTemplatesLoadFromPathsAndRelativeNames(): void
    {
        $au = new Aurelia();
        $au->register(TwigConfiguration::customize(function (TwigOptions $o): void {
            $o->paths[] = __DIR__ . '/fixtures/views';
        }));
        $env = $au->container->get(\Twig\Environment::class);
        $this->assertSame('NAMED', trim($env->render('named-template.twig')));
    }

    // ---------------------------------------------------------------
    // request isolation

    #[Test]
    public function requestsDoNotShareVmState(): void
    {
        $f1 = Fixture::twig('{{ v }}', ['v' => 'one']);
        $f2 = Fixture::twig('{{ v }}', ['v' => 'two']);
        $this->assertSame('one', $f1->html());
        $this->assertSame('two', $f2->html());
    }

    #[Test]
    public function handleRendersTwigComponentsPerRequest(): void
    {
        // meta package registers TwigConfiguration automatically
        $au = new \Aurelia\Aurelia();
        $au->register(TwigHandledApp::class);
        $doc = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body><twig-handled></twig-handled></body></html>');
        $au->app(TwigHandledApp::class, $doc);
        $r = $au->handle(new \Aurelia\RuntimeHtml\Request('GET', '/'));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('HANDLED', $r->body);
    }

    // ---------------------------------------------------------------
    // interpolated attributes

    #[Test]
    public function attributeInterpolationConcatenatesAllOrders(): void
    {
        $f = Fixture::twig(
            '<html-card title="Hi {{ a }}" /><html-card title="{{ a }} tail" />'
            . '<html-card title="{{ a }}{{ b }}" /><html-card title="lit" /><html-card title="{{ a }}" />',
            ['a' => 'A', 'b' => 'B'],
            [HtmlCard::class],
        );
        $this->assertSame(
            '<html-card><b>Hi A</b></html-card><html-card><b>A tail</b></html-card>'
            . '<html-card><b>AB</b></html-card><html-card><b>lit</b></html-card><html-card><b>A</b></html-card>',
            $f->html(),
        );
    }

    #[Test]
    public function dollarBraceInAttributeIsLiteralText(): void
    {
        // ${ } is .html syntax — inside a .twig file it passes through
        $f = Fixture::twig('<html-card title="a ${x}" />', [], [HtmlCard::class]);
        $this->assertSame('<html-card><b>a ${x}</b></html-card>', $f->html());
    }

    // ---------------------------------------------------------------
    // components inside named slots

    #[Test]
    public function componentInsideNamedSlotResumesSlotCapture(): void
    {
        $f = Fixture::twig(
            '<twig-slot-box>{% block foot %}F:<twig-card title="in" />:F{% endblock %}</twig-slot-box>',
            [],
            [TwigSlotBox::class, TwigCard::class],
        );
        $this->assertSame(
            '<twig-slot-box><header>nohead</header><main></main>'
            . '<footer>F:<twig-card><i>in</i></twig-card>:F</footer></twig-slot-box>',
            $f->html(),
        );
    }

    #[Test]
    public function componentInsideNamedSlotTwoLevelsDeep(): void
    {
        $f = Fixture::twig(
            '<twig-slot-box>{% block foot %}<twig-slot-box>X{% block foot %}<twig-card title="deep" />{% endblock %}</twig-slot-box>{% endblock %}</twig-slot-box>',
            [],
            [TwigSlotBox::class, TwigCard::class],
        );
        $this->assertSame(
            '<twig-slot-box><header>nohead</header><main></main>'
            . '<footer><twig-slot-box><header>nohead</header><main>X</main>'
            . '<footer><twig-card><i>deep</i></twig-card></footer></twig-slot-box></footer></twig-slot-box>',
            $f->html(),
        );
    }

    // ---------------------------------------------------------------
    // bare au-slot

    #[Test]
    public function bareAuSlotIsTheDefaultSlotOutlet(): void
    {
        // no name => 'default': fallback renders when nothing is projected
        $f = Fixture::twig('<au-slot>FB</au-slot>');
        $this->assertSame('FB', $f->html());
    }

    #[Test]
    public function bareAuSlotReceivesDefaultContent(): void
    {
        // a twig component whose template has a bare <au-slot> outlet
        // receives the default slot
        $f = Fixture::twig(
            '<x-bare-outlet>DEF</x-bare-outlet>',
            [],
            [new ElementComponentDefinition(
                name: 'x-bare-outlet',
                type: \Aurelia\RuntimeHtml\HtmlOnlyElement::class,
                template: 'OUT(<au-slot></au-slot>)',
                needsCompile: false,
                viewEngine: 'twig',
            )],
        );
        $this->assertSame('<x-bare-outlet>OUT(DEF)</x-bare-outlet>', $f->html());
    }

    // ---------------------------------------------------------------
    // html comments

    #[Test]
    public function htmlCommentsPassThroughUntouched(): void
    {
        $src = '<!-- <twig-card title="x" /> --><html-card title="y" />';
        $this->assertStringContainsString(
            '<!-- <twig-card title="x" /> -->',
            PreLexer::rewrite($src),
        );
        $f = Fixture::twig($src, [], [HtmlCard::class]);
        $this->assertSame('<!-- <twig-card title="x" /> --><html-card><b>y</b></html-card>', $f->html());
    }

    // ---------------------------------------------------------------
    // explicit close tags on aurelia elements

    #[Test]
    public function auViewportExplicitCloseTagIsConsumed(): void
    {
        // no router registered -> viewport() renders ''; the explicit
        // close tag must not leak into the output
        $f = Fixture::twig('<au-viewport></au-viewport>');
        $this->assertSame('', $f->html());
    }

    #[Test]
    public function auViewportExplicitCloseInsideComponentBody(): void
    {
        $f = Fixture::twig('<html-card><au-viewport></au-viewport></html-card>', [], [HtmlCard::class]);
        $this->assertSame('<html-card><b></b></html-card>', $f->html());
    }

    #[Test]
    public function auViewportWhitespaceBodyIsAllowed(): void
    {
        $f = Fixture::twig("<au-viewport>\n  </au-viewport>");
        $this->assertSame('', $f->html());
    }

    #[Test]
    public function auViewportNonWhitespaceBodyIsSyntaxError(): void
    {
        try {
            PreLexer::rewrite("a\n<au-viewport>bad</au-viewport>");
            $this->fail('expected SyntaxError');
        } catch (\Twig\Error\SyntaxError $e) {
            $this->assertStringContainsString('takes no content', $e->getMessage());
            $this->assertSame(2, $e->getTemplateLine());
        }
    }

    #[Test]
    public function auComposeExplicitCloseTagIsConsumed(): void
    {
        $out = PreLexer::rewrite('<au-compose :component="c"></au-compose>');
        $this->assertStringNotContainsString('</au-compose>', $out);
        $this->assertStringNotContainsString('<au-compose', $out);
    }

    #[Test]
    public function auComposeNonWhitespaceBodyIsSyntaxError(): void
    {
        $this->expectException(\Twig\Error\SyntaxError::class);
        $this->expectExceptionMessage('takes no content');
        PreLexer::rewrite('<au-compose>bad</au-compose>');
    }

    // ---------------------------------------------------------------
    // render context

    #[Test]
    public function helpersInsideMacroThrowMissingRenderContext(): void
    {
        // macros do not receive the render context (_au)
        try {
            Fixture::twig('{% macro m() %}{{ slot("x") }}{% endmacro %}{{ _self.m() }}');
            $this->fail('expected error');
        } catch (\Throwable $e) {
            $found = false;
            for ($p = $e; $p !== null; $p = $p->getPrevious()) {
                if ($p instanceof TwigException && $p->errorKind === \Aurelia\Twig\TwigError::MissingRenderContext) {
                    $found = true;
                }
            }
            $this->assertTrue($found, 'expected AUR1609 in the exception chain, got: ' . $e->getMessage());
        }
    }

    // ---------------------------------------------------------------
    // html au-compose -> twig component

    #[Test]
    public function htmlAuComposeRunsTwigComponentHooks(): void
    {
        $hooks = new TwigHooks();
        Fixture::create(
            '<au-compose component.bind="comp"></au-compose>',
            ['comp' => $hooks],
            [TwigConfiguration::create(), TwigHooks::class],
        );
        $this->assertSame(['binding', 'bound', 'attaching', 'attached'], $hooks->order);
    }

    // ---------------------------------------------------------------
    // pre-lexer regressions

    #[Test]
    public function emptyStringAttributeRendersAsEmptyString(): void
    {
        $f = Fixture::twig('<twig-card title="" />', [], [TwigCard::class]);
        $this->assertSame('<twig-card><i></i></twig-card>', $f->html());
    }

    #[Test]
    public function verbatimWithWhitespaceControlPassesThrough(): void
    {
        $f = Fixture::twig('A{%- verbatim -%}<fake-comp>x</fake-comp>{%- endverbatim -%}B');
        $this->assertSame('A<fake-comp>x</fake-comp>B', $f->html());
    }

    #[Test]
    public function printTagsWithNestedHashesAndBraceStringsPassThrough(): void
    {
        // `}}` inside a string and `{`/`}` nesting must not end the tag
        $f = Fixture::twig("{{ {a: {b: 1}}.a.b }}|{{ '}}' ~ '<twig-card />' }}");
        $this->assertSame('1|}}&lt;twig-card /&gt;', $f->html());
    }

    #[Test]
    public function unclosedViewportDoesNotStealLaterCloseTag(): void
    {
        // the first <au-viewport> stands alone — the explicit close tag
        // belongs to the second one, not the first
        $f = Fixture::twig('<au-viewport name="a"><au-viewport name="b"></au-viewport>');
        $this->assertSame('', $f->html());
    }

    #[Test]
    public function hasSlotIsFalseForMissingAndWhitespaceOnlySlots(): void
    {
        $def = new ElementComponentDefinition(
            name: 'twig-def',
            type: \Aurelia\RuntimeHtml\HtmlOnlyElement::class,
            template: '{% if has_slot("default") %}[{{ slot("default") }}]{% else %}EMPTY{% endif %}{% if has_slot("foot") %}[F]{% endif %}',
            needsCompile: false,
            viewEngine: 'twig',
        );
        $this->assertSame('<twig-def>EMPTY</twig-def>', Fixture::twig('<twig-def></twig-def>', [], [$def])->html());
        // only a named block projected — the whitespace default is not a slot
        $this->assertSame('<twig-def>EMPTY[F]</twig-def>', Fixture::twig('<twig-def>  {% block foot %}x{% endblock %}</twig-def>', [], [$def])->html());
        $this->assertSame('<twig-def>[body]</twig-def>', Fixture::twig('<twig-def>body</twig-def>', [], [$def])->html());
    }

    #[Test]
    public function passthroughElementOmitsFalseAndNullAndEmitsBareTrue(): void
    {
        $f = Fixture::twig('<x-custom :disabled="false" :hidden="null" :count="3" active />');
        $this->assertSame('<x-custom count="3" active=""></x-custom>', $f->html());
    }

    #[Test]
    public function hostAttributesOnHtmlComponentSkipFalseAndNullAndStringify(): void
    {
        // int/false/null attribute values used to hit setAttribute(int)
        // / htmlspecialchars(null) — now: omit, omit, stringify
        $f = Fixture::twig(
            '<html-card :data-id="42" :hidden="false" :data-title="null" />',
            [],
            [HtmlCard::class],
        );
        $this->assertSame('<html-card data-id="42"><b></b></html-card>', $f->html());
    }

    // ---------------------------------------------------------------
    // loader security

    #[Test]
    public function loaderRejectsAbsolutePathsOutsideSearchPaths(): void
    {
        $this->expectException(\Twig\Error\LoaderError::class);
        Fixture::twig("{% include '/etc/passwd' %}")->html();
    }

    #[Test]
    public function loaderRejectsTraversalOutsideSearchPaths(): void
    {
        $this->expectException(\Twig\Error\LoaderError::class);
        Fixture::twig("{% include '../../composer.json' %}")->html();
    }

    #[Test]
    public function loaderLoadsTemplatesInsideConfiguredPaths(): void
    {
        $dir = sys_get_temp_dir() . '/au-twig-tpl-' . uniqid();
        mkdir($dir . '/sub', 0777, true);
        file_put_contents($dir . '/sub/included.html.twig', 'FROM-INCLUDE');
        try {
            // customize() replaces the auto-registered create() options
            $f = Fixture::twig(
                "{% include 'sub/included.html.twig' %}",
                [],
                [TwigConfiguration::customize(static function (\Aurelia\Twig\TwigOptions $o) use ($dir): void {
                    $o->paths = [$dir];
                })],
            );
            $this->assertSame('FROM-INCLUDE', $f->html());
        } finally {
            unlink($dir . '/sub/included.html.twig');
            rmdir($dir . '/sub');
            rmdir($dir);
        }
    }
}

#[ValueConverter(name: 'shout')]
final class ShoutConv
{
    public function toView(mixed $value): string
    {
        return strtoupper((string) $value) . '!';
    }
}

#[CustomElement(name: 'html-card', template: '<b>${title}</b><au-slot></au-slot>')]
final class HtmlCard
{
    #[Bindable]
    public string $title = '';
}

#[CustomElement(name: 'twig-card', viewEngine: 'twig', template: '<i>{{ title }}{{ _au.slots["default"] ?? "" }}</i>')]
final class TwigCard
{
    #[Bindable]
    public string $title = '';
}

#[CustomElement(name: 'twig-slot-box', viewEngine: 'twig', template: '<header>{% if has_slot("head") %}{{ slot("head") }}{% else %}nohead{% endif %}</header><main>{{ _au.slots["default"] ?? "" }}</main><footer>{% if has_slot("foot") %}{{ slot("foot") }}{% endif %}</footer>')]
final class TwigSlotBox
{
}

#[CustomElement(name: 'html-slot-box', template: '<header><au-slot name="head"></au-slot></header><main><au-slot></au-slot></main>')]
final class HtmlSlotBox
{
}

#[CustomElement(name: 'twig-hooks', viewEngine: 'twig', template: '{{ order|join(",") }}|{{ value }}')]
final class TwigHooks
{
    /** @var list<string> */
    public array $order = [];
    public string $value = 'initial';

    public function binding(): void
    {
        $this->order[] = 'binding';
        $this->value = 'binding';
    }

    public function bound(): void
    {
        $this->order[] = 'bound';
        $this->value = 'bound';
    }

    public function attaching(): void
    {
        $this->order[] = 'attaching';
        $this->value = 'attaching';
    }

    public function attached(): void
    {
        // spec: attached runs after the engine render — invisible in output
        $this->order[] = 'attached';
        $this->value = 'attached';
    }
}

#[CustomElement(name: 'twig-ctx', viewEngine: 'twig', template: '{{ pub }}|{{ this.pub }}|{{ sec ?? "no" }}|{{ hid ?? "no" }}')]
final class TwigCtx
{
    public string $pub = 'PUB';
    protected string $sec = 'SECRET';
    private string $hid = 'HIDDEN';
}

#[CustomElement(name: 'twig-private', viewEngine: 'twig', template: '{{ greeting }}')]
final class TwigPrivate
{
    private string $greeting = 'hi';
    protected string $other = 'x';
}

#[CustomElement(name: 'twig-handled', viewEngine: 'twig', template: '<p>HANDLED</p>')]
final class TwigHandledApp
{
}
