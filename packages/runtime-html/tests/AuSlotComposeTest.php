<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\RuntimeHtml\Bindable;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * au-slot projection + au-compose specs (ported from aurelia-core
 * __tests__/3-runtime-html/au-slot.spec.tsx, au-compose.spec.ts).
 */
final class AuSlotComposeTest extends TestCase
{
    #[Test]
    public function projects_content_into_default_slot(): void
    {
        $f = Fixture::create('<card-el><b>slotted</b></card-el>', [], [CardEl::class]);
        $f->assertHtml('<card-el><section><b>slotted</b></section></card-el>');
    }

    #[Test]
    public function renders_fallback_when_no_projection(): void
    {
        $f = Fixture::create('<card-el></card-el>', [], [CardEl::class]);
        $f->assertHtml('<card-el><section><i>fallback</i></section></card-el>');
    }

    #[Test]
    public function projects_into_named_slots(): void
    {
        $f = Fixture::create(
            '<named-card><h1 au-slot="header">H</h1><p au-slot="body">B</p></named-card>',
            [],
            [NamedCard::class],
        );
        $f->assertHtml('<named-card><header><h1>H</h1></header><main><p>B</p></main></named-card>');
    }

    #[Test]
    public function named_slot_fallback_when_unfilled(): void
    {
        $f = Fixture::create('<named-card><h1 au-slot="header">H</h1></named-card>', [], [NamedCard::class]);
        $f->assertHtml('<named-card><header><h1>H</h1></header><main><u>empty</u></main></named-card>');
    }

    #[Test]
    public function host_bindable_available_in_slot_scope(): void
    {
        $f = Fixture::create(
            '<host-el msg.bind="m"><template au-slot>${$host.msg}</template></host-el>',
            ['m' => 'hostmsg'],
            [HostEl::class],
        );
        $f->assertHtml('<host-el><div>hostmsg</div></host-el>');
    }

    #[Test]
    public function compose_renders_component_class(): void
    {
        $f = Fixture::create(
            '<au-compose component.bind="cmp"></au-compose>',
            ['cmp' => GreetingEl::class],
            [GreetingEl::class],
        );
        // au-compose is containerless: the composed view renders the
        // component's template without a host element
        $f->assertHtml('<p>hi</p>');
    }

    #[Test]
    public function compose_renders_template_over_instance(): void
    {
        // template attr values interpolate in the *host* scope, so a
        // literal template renders the composed view's vm scope only
        $vm = new class {
            public string $who = 'ann';
        };
        $f = Fixture::create(
            '<au-compose component.bind="vm" template="<i>static</i>"></au-compose>',
            ['vm' => $vm],
        );
        $f->assertHtml('<i>static</i>');
    }

    #[Test]
    public function compose_html_only_template(): void
    {
        $f = Fixture::create('<au-compose template="<u>plain</u>"></au-compose>', []);
        $f->assertHtml('<u>plain</u>');
    }

    #[Test]
    public function compose_explicit_template_overrides_component_template(): void
    {
        // an explicit template must win over the component's own
        $f = Fixture::create(
            '<au-compose component.bind="cmp" template="<em>override</em>"></au-compose>',
            ['cmp' => GreetingEl::class],
            [GreetingEl::class],
        );
        $f->assertHtml('<em>override</em>');
    }

    #[Test]
    public function let_to_binding_context_on_element(): void
    {
        $f = Fixture::create('<div><let x.bind="5"></let>${x}</div>', []);
        $f->assertHtml('<div>5</div>');
    }
}

#[CustomElement(name: 'card-el', template: '<section><au-slot><i>fallback</i></au-slot></section>')]
class CardEl
{
}

#[CustomElement(name: 'named-card', template: '<header><au-slot name="header"></au-slot></header><main><au-slot name="body"><u>empty</u></au-slot></main>')]
class NamedCard
{
}

#[CustomElement(name: 'host-el', template: '<div><au-slot></au-slot></div>')]
class HostEl
{
    #[Bindable]
    public string $msg = '';
}

#[CustomElement(name: 'greeting-el', template: '<p>hi</p>')]
class GreetingEl
{
}
