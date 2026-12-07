<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\Kernel\DI;
use Aurelia\RuntimeHtml\Resources;
use Aurelia\RuntimeHtml\TemplateController;
use Aurelia\TemplateCompiler\AttributeComponentDefinition;
use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Template controller specs (ported from aurelia-core
 * __tests__/3-runtime-html/if.integration.spec.ts, repeat.*.spec.ts,
 * promise.spec.ts, portal.spec.tsx).
 */
final class TemplateControllersTest extends TestCase
{
    #[Test]
    public function template_controller_suffix_is_stripped_for_resource_name(): void
    {
        // `#[TemplateController]` on `ZebraTemplateController` registers
        // as 'zebra' — matching createAttributeDefinition(), not
        // 'zebra-template-controller'
        $container = DI::createContainer();
        Resources::registerClass($container, ZebraTemplateController::class);
        $this->assertSame(ZebraTemplateController::class, $container->find(AttributeComponentDefinition::TYPE, 'zebra'));
    }

    // ------------------------- if / else -------------------------

    #[Test]
    public function if_true_renders_content(): void
    {
        $f = Fixture::create('<div if.bind="v">yes</div>', ['v' => true]);
        $f->assertHtml('<div>yes</div>');
    }

    #[Test]
    public function if_false_renders_nothing(): void
    {
        $f = Fixture::create('<div if.bind="v">yes</div>tail', ['v' => false]);
        $f->assertHtml('tail');
    }

    #[Test]
    public function else_renders_when_if_is_false(): void
    {
        $f = Fixture::create('<div if.bind="v">yes</div><div else>no</div>', ['v' => false]);
        $f->assertHtml('<div>no</div>');
    }

    #[Test]
    public function else_does_not_render_when_if_is_true(): void
    {
        $f = Fixture::create('<div if.bind="v">yes</div><div else>no</div>', ['v' => true]);
        $f->assertHtml('<div>yes</div>');
    }

    #[Test]
    public function else_if_chain_picks_first_truthy(): void
    {
        $tpl = '<div if.bind="a">A</div><div else if.bind="b">B</div><div else>C</div>';
        $f = Fixture::create($tpl, ['a' => false, 'b' => true]);
        $f->assertHtml('<div>B</div>');
        $f = Fixture::create($tpl, ['a' => false, 'b' => false]);
        $f->assertHtml('<div>C</div>');
        $f = Fixture::create($tpl, ['a' => true, 'b' => true]);
        $f->assertHtml('<div>A</div>');
    }

    #[Test]
    public function if_evaluates_expression_truthiness(): void
    {
        // PHP truthiness: [] is falsy
        $f = Fixture::create('<div if.bind="list">x</div>', ['list' => []]);
        $f->assertHtml('');
        $f = Fixture::create('<div if.bind="list">x</div>', ['list' => [1]]);
        $f->assertHtml('<div>x</div>');
        $f = Fixture::create('<div if.bind="s">x</div>', ['s' => '0']);
        $f->assertHtml('');
    }

    #[Test]
    public function nested_if_controllers(): void
    {
        $f = Fixture::create(
            '<div if.bind="a"><span if.bind="b">inner</span></div>',
            ['a' => true, 'b' => true],
        );
        $f->assertHtml('<div><span>inner</span></div>');
    }

    #[Test]
    public function if_on_template_tag(): void
    {
        $f = Fixture::create('<div><template if.bind="v"><b>x</b><i>y</i></template></div>', ['v' => true]);
        $f->assertHtml('<div><b>x</b><i>y</i></div>');
        $f = Fixture::create('<div><template if.bind="v"><b>x</b><i>y</i></template></div>', ['v' => false]);
        $f->assertHtml('<div></div>');
    }

    // ------------------------- repeat -------------------------

    #[Test]
    public function repeat_over_list(): void
    {
        $f = Fixture::create('<li repeat.for="i of items">${i}</li>', ['items' => ['a', 'b', 'c']]);
        $f->assertHtml('<li>a</li><li>b</li><li>c</li>');
    }

    #[Test]
    public function repeat_over_integer(): void
    {
        $f = Fixture::create('<li repeat.for="i of count">${i}</li>', ['count' => 3]);
        $f->assertHtml('<li>0</li><li>1</li><li>2</li>');
    }

    #[Test]
    public function repeat_over_empty_renders_nothing(): void
    {
        $f = Fixture::create('<li repeat.for="i of items">x</li>tail', ['items' => []]);
        $f->assertHtml('tail');
    }

    #[Test]
    public function repeat_assoc_destructuring(): void
    {
        $f = Fixture::create('<li repeat.for="[k,v] of items">${k}=${v}</li>', ['items' => ['x' => 1, 'y' => 2]]);
        $f->assertHtml('<li>x=1</li><li>y=2</li>');
    }

    #[Test]
    public function repeat_object_binding_destructuring(): void
    {
        $f = Fixture::create('<li repeat.for="{a, b} of items">${a}${b}</li>', ['items' => [['a' => 1, 'b' => 2], ['a' => 3, 'b' => 4]]]);
        $f->assertHtml('<li>12</li><li>34</li>');
    }

    #[Test]
    public function repeat_contextual_properties(): void
    {
        // bools stringify PHP-style: true -> '1', false -> ''
        $f = Fixture::create(
            '<li repeat.for="i of items">${$index}-${i}-${$first}-${$last}-${$even}</li>',
            ['items' => ['a', 'b', 'c']],
        );
        $f->assertHtml('<li>0-a-1--1</li><li>1-b---</li><li>2-c--1-1</li>');
    }

    #[Test]
    public function repeat_key_contextual_property(): void
    {
        $f = Fixture::create(
            '<li repeat.for="v of items">${$key}=${v}</li>',
            ['items' => ['x' => 10, 'y' => 20]],
        );
        $f->assertHtml('<li>x=10</li><li>y=20</li>');
        // lists expose the int index as $key too
        $f = Fixture::create(
            '<li repeat.for="v of items">${$key}:${v}</li>',
            ['items' => ['a', 'b']],
        );
        $f->assertHtml('<li>0:a</li><li>1:b</li>');
    }

    #[Test]
    public function repeat_assoc_iterates_values(): void
    {
        // `item of assoc` is the value, like foreach ($x as $v)
        $f = Fixture::create(
            '<li repeat.for="v of items">${v}</li>',
            ['items' => ['x' => 10, 'y' => 20]],
        );
        $f->assertHtml('<li>10</li><li>20</li>');
    }

    #[Test]
    public function repeat_assoc_key_value_destructuring(): void
    {
        // `[k, v] of x` is foreach ($x as $k => $v)
        $f = Fixture::create(
            '<li repeat.for="[k, v] of items">${k}=${v}</li>',
            ['items' => ['x' => 10, 'y' => 20]],
        );
        $f->assertHtml('<li>x=10</li><li>y=20</li>');
    }

    #[Test]
    public function repeat_inside_if(): void
    {
        $f = Fixture::create(
            '<ul if.bind="show"><li repeat.for="i of items">${i}</li></ul>',
            ['show' => true, 'items' => ['x']],
        );
        $f->assertHtml('<ul><li>x</li></ul>');
        $f = Fixture::create(
            '<ul if.bind="show"><li repeat.for="i of items">${i}</li></ul>',
            ['show' => false, 'items' => ['x']],
        );
        $f->assertHtml('');
    }

    #[Test]
    public function repeat_inside_repeat(): void
    {
        $f = Fixture::create(
            '<div repeat.for="row of rows"><b repeat.for="c of row">${c}</b></div>',
            ['rows' => [[1, 2], [3]]],
        );
        $f->assertHtml('<div><b>1</b><b>2</b></div><div><b>3</b></div>');
    }

    #[Test]
    public function repeat_over_computed_expression(): void
    {
        $f = Fixture::create('<li repeat.for="i of count * 2">${i}</li>', ['count' => 3]);
        $f->assertHtml('<li>0</li><li>1</li><li>2</li><li>3</li><li>4</li><li>5</li>');
    }

    // ------------------------- with -------------------------

    #[Test]
    public function with_scopes_to_value(): void
    {
        $f = Fixture::create('<div with.bind="o">${a}${b}</div>', ['o' => ['a' => 1, 'b' => 2]]);
        $f->assertHtml('<div>12</div>');
    }

    #[Test]
    public function with_parent_access(): void
    {
        $f = Fixture::create('<div with.bind="o">${a}${$parent.p}</div>', ['o' => ['a' => 1], 'p' => 'P']);
        $f->assertHtml('<div>1P</div>');
    }

    // ------------------------- switch / case -------------------------

    #[Test]
    public function switch_renders_matching_case(): void
    {
        $tpl = '<div switch.bind="s"><span case="a">A</span><span case="b">B</span></div>';
        $f = Fixture::create($tpl, ['s' => 'a']);
        $f->assertHtml('<div><span>A</span></div>');
        $f = Fixture::create($tpl, ['s' => 'b']);
        $f->assertHtml('<div><span>B</span></div>');
    }

    #[Test]
    public function switch_default_case(): void
    {
        $f = Fixture::create(
            '<div switch.bind="s"><span case="a">A</span><span default-case>D</span></div>',
            ['s' => 'z'],
        );
        $f->assertHtml('<div><span>D</span></div>');
    }

    #[Test]
    public function switch_fall_through_renders_consecutive_cases(): void
    {
        $f = Fixture::create(
            '<div switch.bind="s"><span case="value: a; fall-through: true">A</span><span case="b">B</span></div>',
            ['s' => 'a'],
        );
        $f->assertHtml('<div><span>A</span><span>B</span></div>');
    }

    // ------------------------- promise -------------------------

    #[Test]
    public function promise_value_renders_then_branch(): void
    {
        $f = Fixture::create(
            '<div promise.bind="p"><span pending>wait</span><span then.bind="v">done ${v}</span><span catch>e</span></div>',
            ['p' => 'ok'],
        );
        $f->assertHtml('<div><span>done ok</span></div>');
    }

    #[Test]
    public function promise_throwable_renders_catch_branch(): void
    {
        $f = Fixture::create(
            '<div promise.bind="p"><span pending>wait</span><span then.bind="v">done</span><span catch.bind="e">err ${e.message}</span></div>',
            ['p' => new \RuntimeException('boom')],
        );
        $f->assertHtml('<div><span>err boom</span></div>');
    }

    #[Test]
    public function promise_then_plain_attr_exposes_value(): void
    {
        // `then="data"` is the attribute-pattern form of then.from-view
        $f = Fixture::create(
            '<div promise.bind="p"><span then="data">got ${data}</span></div>',
            ['p' => 42],
        );
        $f->assertHtml('<div><span>got 42</span></div>');
    }

    #[Test]
    public function promise_catch_plain_attr_exposes_throwable(): void
    {
        $f = Fixture::create(
            '<div promise.bind="p"><span then="d">got</span><span catch="e">err ${e.message}</span></div>',
            ['p' => new \LogicException('bang')],
        );
        $f->assertHtml('<div><span>err bang</span></div>');
    }

    #[Test]
    public function promise_nested_template_form(): void
    {
        // documented form: promise/then/catch on nested <template>s
        $f = Fixture::create(
            '<div><template promise.bind="p"><template then="data">got ${data}</template>'
            . '<template catch="e">err ${e.message}</template></template></div>',
            ['p' => 'yes'],
        );
        $f->assertHtml('<div>got yes</div>');
    }

    #[Test]
    public function promise_eval_exception_renders_catch(): void
    {
        // an expression that throws during evaluation routes to catch
        $f = Fixture::create(
            '<div promise.bind="x | missingConverter"><span then="d">got</span><span catch="e">err ${e.message}</span></div>',
            ['x' => 1],
        );
        $this->assertStringContainsString('err ', $f->html());
        $this->assertStringContainsString('missingConverter', $f->html());
    }

    // ------------------------- portal -------------------------

    #[Test]
    public function portal_moves_content_to_target(): void
    {
        $f = Fixture::create(
            '<div><div id="dest"></div><div portal="target: #dest"><span>p</span></div></div>',
            [],
        );
        // the portal'd element itself moves into the target
        $f->assertHtml('<div><div id="dest"><div><span>p</span></div></div></div>');
    }

    // ------------------------- misc -------------------------

    #[Test]
    public function show_false_hides_element(): void
    {
        $f = Fixture::create('<div show.bind="v">x</div>', ['v' => false]);
        $f->assertHtml('<div style="display: none">x</div>');
        $f = Fixture::create('<div show.bind="v">x</div>', ['v' => true]);
        $f->assertHtml('<div>x</div>');
    }

    #[Test]
    public function let_declares_local_binding(): void
    {
        $f = Fixture::create('<let full-name.bind="first + last"></let><div>${fullName}</div>', ['first' => 'a', 'last' => 'b']);
        $f->assertHtml('<div>ab</div>');
    }

    #[Test]
    public function let_to_binding_context(): void
    {
        $f = Fixture::create('<let to-binding-context x.bind="1"></let><div>${x}</div>', []);
        $f->assertHtml('<div>1</div>');
    }

    #[Test]
    public function focus_attribute_present_is_noop_on_server(): void
    {
        $f = Fixture::create('<input focus.bind="f" value.bind="v">', ['f' => true, 'v' => 'x']);
        $f->assertHtml('<input value="x">');
    }
}

#[TemplateController]
final class ZebraTemplateController
{
}
