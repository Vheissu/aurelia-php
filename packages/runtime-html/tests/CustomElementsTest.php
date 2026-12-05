<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\RuntimeHtml\Bindable;
use Aurelia\RuntimeHtml\CustomAttribute;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Custom element / custom attribute specs (ported from aurelia-core
 * __tests__/3-runtime-html/custom-elements.*.spec.ts,
 * custom-attributes.spec.ts, containerless.spec.ts,
 * template-compiler.ref.spec.ts, spread specs, shadow DOM specs).
 */
final class CustomElementsTest extends TestCase
{
    #[Test]
    public function renders_custom_element_template(): void
    {
        $f = Fixture::create('<greeting-card></greeting-card>', [], [GreetingCard::class]);
        $f->assertHtml('<greeting-card><p>hello</p></greeting-card>');
    }

    #[Test]
    public function binds_bindable_property(): void
    {
        $f = Fixture::create('<person-card name.bind="n"></person-card>', ['n' => 'sam'], [PersonCard::class]);
        $f->assertHtml('<person-card><b>sam</b></person-card>');
    }

    #[Test]
    public function bindable_receives_literal_value(): void
    {
        $f = Fixture::create('<person-card name="kim"></person-card>', [], [PersonCard::class]);
        $f->assertHtml('<person-card><b>kim</b></person-card>');
    }

    #[Test]
    public function nested_custom_elements(): void
    {
        $f = Fixture::create('<outer-el></outer-el>', [], [OuterEl::class, InnerEl::class]);
        $f->assertHtml('<outer-el>outer-<inner-el>inner</inner-el></outer-el>');
    }

    #[Test]
    public function containerless_element_leaves_no_host(): void
    {
        $f = Fixture::create('<div><cl-badge></cl-badge></div>', [], [ClBadge::class]);
        $f->assertHtml('<div><em>badge</em></div>');
    }

    #[Test]
    public function containerless_template_controller(): void
    {
        $f = Fixture::create('<ul><li repeat.for="i of items" containerless>${i}</li></ul>', ['items' => ['a']]);
        $f->assertHtml('<ul><li>a</li></ul>');
    }

    #[Test]
    public function static_au_definition(): void
    {
        $f = Fixture::create('<static-el></static-el>', [], [StaticEl::class]);
        $f->assertHtml('<static-el><u>static</u></static-el>');
    }

    #[Test]
    public function name_inferred_from_class_name(): void
    {
        // InferredWidget -> inferred-widget by kebab-case convention
        $f = Fixture::create('<inferred-widget></inferred-widget>', [], [InferredWidget::class]);
        $f->assertHtml('<inferred-widget><q>ok</q></inferred-widget>');
    }

    #[Test]
    public function custom_attribute_runs_lifecycle(): void
    {
        $f = Fixture::create('<div marker></div>', [], [MarkerAttr::class]);
        $f->assertHtml('<div data-marked="1"></div>');
    }

    #[Test]
    public function custom_attribute_multi_bindings(): void
    {
        $f = Fixture::create('<div style-attr="color.bind: c; weight: bold">x</div>', ['c' => 'red'], [StyleAttr::class]);
        $f->assertHtml('<div style="color: red; font-weight: bold">x</div>');
    }

    #[Test]
    public function element_ref_assigns_element(): void
    {
        $component = new \stdClass();
        $f = Fixture::create('<div element.ref="el">x</div>', $component);
        $this->assertInstanceOf(\Dom\Element::class, $component->el);
    }

    #[Test]
    public function component_ref_assigns_view_model(): void
    {
        $component = new \stdClass();
        $f = Fixture::create('<person-card component.ref="pc" name="x"></person-card>', $component, [PersonCard::class]);
        $this->assertInstanceOf(PersonCard::class, $component->pc);
    }

    #[Test]
    public function lifecycle_hooks_run_in_order(): void
    {
        LifecycleEl::$log = [];
        $f = Fixture::create('<lifecycle-el></lifecycle-el>', [], [LifecycleEl::class]);
        $f->assertHtml('<lifecycle-el><span>lc</span></lifecycle-el>');
        $this->assertSame(
            ['hydrating', 'hydrated', 'created', 'binding', 'bound', 'attaching', 'attached'],
            LifecycleEl::$log,
        );
    }

    #[Test]
    public function shadow_dom_emits_declarative_template(): void
    {
        $f = Fixture::create('<shadow-box></shadow-box>', [], [ShadowBox::class]);
        $html = $f->html();
        $this->assertStringContainsString('<template shadowrootmode="open">', $html);
        $this->assertStringContainsString('<b>shadow</b>', $html);
    }

    #[Test]
    public function as_element_renders_as_different_tag(): void
    {
        $f = Fixture::create('<div as-element="greeting-card"></div>', [], [GreetingCard::class]);
        $f->assertHtml('<div><p>hello</p></div>');
    }

    #[Test]
    public function local_element_compiles(): void
    {
        $f = Fixture::create(
            '<template as-custom-element="local-el"><bindable name="msg"></bindable><i>${msg}</i></template><local-el msg.bind="m"></local-el>',
            ['m' => 'local!'],
        );
        $f->assertHtml('<local-el><i>local!</i></local-el>');
    }

    #[Test]
    public function spread_transfers_attributes(): void
    {
        $f = Fixture::create(
            '<capture-el title.bind="t" data-x="1"></capture-el>',
            ['t' => 'hi'],
            [CaptureEl::class],
        );
        // captured attrs land on the inner element with ...$attrs
        $f->assertHtml('<capture-el><div data-x="1" title="hi"></div></capture-el>');
    }

    #[Test]
    public function user_html_comments_preserved(): void
    {
        $f = Fixture::create('<div><!-- keep me -->x</div>', []);
        $f->assertHtml('<div><!-- keep me -->x</div>');
    }

    #[Test]
    public function no_compiler_markers_in_output(): void
    {
        $f = Fixture::create('<div if.bind="v">a</div><span repeat.for="i of [1,2]">${i}</span>', ['v' => true]);
        $html = $f->html();
        $this->assertStringNotContainsString('<!--au', $html);
        $this->assertStringNotContainsString('au-start', $html);
        $this->assertStringNotContainsString('au-end', $html);
    }

    #[Test]
    public function import_from_class_string(): void
    {
        $f = Fixture::create(
            '<import from="Aurelia\RuntimeHtml\Tests\GreetingCard"></import><greeting-card></greeting-card>',
            [],
        );
        $f->assertHtml('<greeting-card><p>hello</p></greeting-card>');
    }

    #[Test]
    public function imported_html_only_element_extracts_bindables(): void
    {
        $f = Fixture::create(
            '<import from="' . __DIR__ . '/fixtures/hello-el.html"></import><hello-el who="you"></hello-el>',
            [],
        );
        $f->assertHtml('<hello-el><span>Hello you</span></hello-el>');
    }

    #[Test]
    public function imported_html_only_element_binds_bindable_expression(): void
    {
        $f = Fixture::create(
            '<import from="' . __DIR__ . '/fixtures/hello-el.html"></import><hello-el who.bind="n"></hello-el>',
            ['n' => 'from scope'],
        );
        $f->assertHtml('<hello-el><span>Hello from scope</span></hello-el>');
    }

    #[Test]
    public function imported_html_only_bindable_honours_attribute_name(): void
    {
        $f = Fixture::create(
            '<import from="' . __DIR__ . '/fixtures/greet-el.html"></import><greet-el whom="pal"></greet-el>',
            [],
        );
        $f->assertHtml('<greet-el><span>Greetings pal</span></greet-el>');
    }

    #[Test]
    public function import_relative_to_template_file_extracts_bindables(): void
    {
        $f = Fixture::create('<imports-root></imports-root>', [], [ImportsRoot::class]);
        $f->assertHtml('<imports-root><hello-el><span>Hello there</span></hello-el><hello-el><span>Hello bound</span></hello-el></imports-root>');
    }
}

#[CustomElement(name: 'greeting-card', template: '<p>hello</p>')]
class GreetingCard
{
}

#[CustomElement(name: 'imports-root', templateFile: 'imports-root.html')]
class ImportsRoot
{
    public string $n = 'bound';
}

#[CustomElement(name: 'person-card', template: '<b>${name}</b>')]
class PersonCard
{
    #[Bindable]
    public string $name = '';
}

#[CustomElement(name: 'inner-el', template: 'inner')]
class InnerEl
{
}

#[CustomElement(name: 'outer-el', template: 'outer-<inner-el></inner-el>', dependencies: [InnerEl::class])]
class OuterEl
{
}

#[CustomElement(name: 'cl-badge', template: '<em>badge</em>', containerless: true)]
class ClBadge
{
}

class StaticEl
{
    /** @var array<string, mixed> */
    public static array $au = [
        'type' => 'custom-element',
        'name' => 'static-el',
        'template' => '<u>static</u>',
    ];
}

#[CustomElement(template: '<q>ok</q>')]
class InferredWidget
{
}

#[CustomAttribute(name: 'marker')]
class MarkerAttr
{
    public function __construct(private readonly ?\Dom\Element $element)
    {
    }

    public function bound(Controller $initiator, ?Controller $parent): void
    {
        $this->element?->setAttribute('data-marked', '1');
    }
}

#[CustomAttribute(name: 'style-attr', bindables: ['color', 'weight'])]
class StyleAttr
{
    public string $color = '';
    public string $weight = '';

    public function __construct(private readonly ?\Dom\Element $element)
    {
    }

    public function bound(Controller $initiator, ?Controller $parent): void
    {
        $parts = [];
        if ($this->color !== '') {
            $parts[] = 'color: ' . $this->color;
        }
        if ($this->weight !== '') {
            $parts[] = 'font-weight: ' . $this->weight;
        }
        if ($parts !== [] && $this->element !== null) {
            $this->element->setAttribute('style', implode('; ', $parts));
        }
    }
}

#[CustomElement(name: 'lifecycle-el', template: '<span>lc</span>')]
class LifecycleEl
{
    /** @var list<string> */
    public static array $log = [];

    public function hydrating(): void
    {
        self::$log[] = 'hydrating';
    }

    public function hydrated(): void
    {
        self::$log[] = 'hydrated';
    }

    public function created(): void
    {
        self::$log[] = 'created';
    }

    public function binding(): void
    {
        self::$log[] = 'binding';
    }

    public function bound(): void
    {
        self::$log[] = 'bound';
    }

    public function attaching(): void
    {
        self::$log[] = 'attaching';
    }

    public function attached(): void
    {
        self::$log[] = 'attached';
    }
}

#[CustomElement(name: 'shadow-box', template: '<b>shadow</b>', shadowOptions: ['mode' => 'open'])]
class ShadowBox
{
}

#[CustomElement(name: 'capture-el', template: '<div ...$attrs></div>', capture: true)]
class CaptureEl
{
}
