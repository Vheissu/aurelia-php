<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\RuntimeHtml\Bindable;
use Aurelia\RuntimeHtml\CustomAttribute;
use Aurelia\RuntimeHtml\Controller;
use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Interpolation + attribute binding specs (ported from
 * aurelia-core __tests__/3-runtime-html/template-compiler.spec.ts and
 * binding-behavior*.spec.ts).
 */
final class InterpolationBindingTest extends TestCase
{
    #[Test]
    public function interpolates_text_content(): void
    {
        $f = Fixture::create('<div>${x}</div>', ['x' => 'hello']);
        $f->assertHtml('<div>hello</div>');
    }

    #[Test]
    public function interpolates_many_text_parts_in_one_node(): void
    {
        $f = Fixture::create('<div>a${x}b${y}c</div>', ['x' => '1', 'y' => '2']);
        $f->assertHtml('<div>a1b2c</div>');
    }

    #[Test]
    public function interpolates_attribute_values(): void
    {
        $f = Fixture::create('<div title="t-${x}-t"></div>', ['x' => 'v']);
        $f->assertHtml('<div title="t-v-t"></div>');
    }

    #[Test]
    public function binds_properties_with_bind_command(): void
    {
        $f = Fixture::create('<div title.bind="x" id.bind="y"></div>', ['x' => 't', 'y' => 'i']);
        $f->assertHtml('<div title="t" id="i"></div>');
    }

    #[Test]
    public function camel_cases_property_targets(): void
    {
        $f = Fixture::create('<div text-content.bind="x"></div>', ['x' => 'v']);
        $f->assertHtml('<div>v</div>');
    }

    #[Test]
    public function null_removes_attribute(): void
    {
        $f = Fixture::create('<div title.bind="x" class.bind="c">y</div>', ['x' => null, 'c' => 'a']);
        $f->assertHtml('<div class="a">y</div>');
    }

    #[Test]
    public function merges_class_binding_with_static_class(): void
    {
        $f = Fixture::create('<div class="static" class.bind="x">y</div>', ['x' => 'dyn']);
        $f->assertHtml('<div class="static dyn">y</div>');
    }

    #[Test]
    public function merges_style_binding_with_static_style(): void
    {
        $f = Fixture::create('<div style="color: red" style.bind="x">y</div>', ['x' => 'font-size: 12px']);
        $f->assertHtml('<div style="color: red; font-size: 12px">y</div>');
    }

    #[Test]
    public function dot_class_command_toggles_single_class(): void
    {
        $f = Fixture::create('<div class="a" x.class="on">y</div>', ['on' => true]);
        $f->assertHtml('<div class="a x">y</div>');
        $f = Fixture::create('<div class="a" x.class="on">y</div>', ['on' => false]);
        $f->assertHtml('<div class="a">y</div>');
    }

    #[Test]
    public function dot_style_command_writes_single_property(): void
    {
        $f = Fixture::create('<div height.style="h">y</div>', ['h' => '10px']);
        $f->assertHtml('<div style="height: 10px">y</div>');
    }

    #[Test]
    public function interpolates_style_attribute(): void
    {
        $f = Fixture::create('<div style="color: ${c}">y</div>', ['c' => 'blue']);
        $f->assertHtml('<div style="color: blue">y</div>');
    }

    #[Test]
    public function checked_binds_boolean(): void
    {
        $f = Fixture::create('<input type="checkbox" checked.bind="c">', ['c' => true]);
        $f->assertHtml('<input type="checkbox" checked>');
        $f = Fixture::create('<input type="checkbox" checked.bind="c">', ['c' => false]);
        $f->assertHtml('<input type="checkbox">');
    }

    #[Test]
    public function select_marks_matching_option_selected(): void
    {
        $f = Fixture::create(
            '<select value.bind="v"><option value="a">A</option><option value="b">B</option></select>',
            ['v' => 'b'],
        );
        $f->assertHtml('<select><option value="a">A</option><option value="b" selected>B</option></select>');
    }

    #[Test]
    public function select_marks_option_from_repeated_items(): void
    {
        $f = Fixture::create(
            '<select value.bind="v"><option repeat.for="o of os" value.bind="o">${o}</option></select>',
            ['v' => 'b', 'os' => ['a', 'b']],
        );
        $f->assertHtml('<select><option value="a">a</option><option value="b" selected>b</option></select>');
    }

    #[Test]
    public function ref_assigns_element_to_scope(): void
    {
        $component = new \stdClass();
        $f = Fixture::create('<div ref="box">x</div>', $component);
        $f->assertHtml('<div>x</div>');
        $this->assertInstanceOf(\Dom\Element::class, $component->box);
    }

    #[Test]
    public function trigger_commands_leave_no_attribute(): void
    {
        $f = Fixture::create('<button click.trigger="go()">go</button>', []);
        $f->assertHtml('<button>go</button>');
    }

    #[Test]
    public function delegate_command_is_removed_in_v2_attribute_remains(): void
    {
        // .delegate was removed in Aurelia 2; the attribute stays in output
        $f = Fixture::create('<button click.delegate="go()">go</button>', []);
        $f->assertHtml('<button click.delegate="go()">go</button>');
    }

    #[Test]
    public function evaluates_expressions_in_interpolation(): void
    {
        $f = Fixture::create('<div>${a + b}</div>', ['a' => 2, 'b' => 3]);
        $f->assertHtml('<div>5</div>');
        $f = Fixture::create('<div>${a + "x"}</div>', ['a' => 1]);
        $f->assertHtml('<div>1x</div>');
    }

    #[Test]
    public function value_converter_with_args(): void
    {
        $f = Fixture::create('<div>${x | wrap:"*"}</div>', ['x' => 'abc'], [Wrap::class]);
        $f->assertHtml('<div>*ABC*</div>');
    }

    #[Test]
    public function binding_behavior_attr_is_noop_marker(): void
    {
        $f = Fixture::create('<div title.bind="x & attr">y</div>', ['x' => 'v']);
        $f->assertHtml('<div title="v">y</div>');
    }

    #[Test]
    public function sanitize_value_converter_strips_scripts(): void
    {
        $f = Fixture::create(
            '<div innerhtml.bind="x | sanitize"></div>',
            ['x' => '<b>ok</b><script>bad()</script>'],
        );
        $f->assertHtml('<div><b>ok</b></div>');
    }

    #[Test]
    public function sanitize_strips_metadata_elements_srcdoc_and_dangerous_poster(): void
    {
        $f = Fixture::create(
            '<div innerhtml.bind="x | sanitize"></div>',
            ['x' => '<b>ok</b><base href="https://evil/"><meta charset="utf-8"><link rel="stylesheet" href="x.css"><video poster="javascript:bad()"></video><img src="ok.png" srcdoc="<p>t</p>">'],
        );
        $f->assertHtml('<div><b>ok</b><video></video><img src="ok.png"></div>');
    }

    #[Test]
    public function two_way_bindable_write_back_feeds_later_target(): void
    {
        // A custom attribute's from-view bindable must write back to the
        // scope at `bound`, before later targets in the same template are
        // evaluated (spec requirement).
        $f = Fixture::create(
            '<div write-back="val.bind: val"></div><span>${val}</span>',
            new \stdClass(),
            [WriteBack::class],
        );
        $f->assertHtml('<div></div><span>wrote</span>');
    }

    #[Test]
    public function later_binding_reads_from_view_written_property(): void
    {
        $component = new \stdClass();
        $component->seed = 'start';
        $f = Fixture::create(
            '<div write-back="val.bind: seed"></div><b title.bind="seed"></b>',
            $component,
            [WriteBack::class],
        );
        $f->assertHtml('<div></div><b title="wrote"></b>');
        $this->assertSame('wrote', $component->seed);
    }

    #[Test]
    public function stringify_error_names_the_interpolation_source(): void
    {
        try {
            Fixture::create('<p>${a ?: "d"}</p>', ['a' => ['b' => 1]]);
            $this->fail('expected RuntimeException');
        } catch (\Aurelia\Runtime\RuntimeException $e) {
            $this->assertStringContainsString('a ?: "d"', $e->getMessage());
            $this->assertStringNotContainsString('"expression"', $e->getMessage());
        }
    }

    #[Test]
    public function stringify_error_names_the_bind_expression(): void
    {
        try {
            Fixture::create('<p title.bind="x + y">y</p>', ['x' => [1], 'y' => 2]);
            $this->fail('expected RuntimeException');
        } catch (\Aurelia\Runtime\RuntimeException $e) {
            $this->assertStringContainsString('x + y', $e->getMessage());
        }
    }

    #[Test]
    public function stringify_error_names_second_interpolation_in_text(): void
    {
        try {
            Fixture::create('<p>ok ${a} and ${b}</p>', ['a' => 'x', 'b' => new \DateTime()]);
            $this->fail('expected RuntimeException');
        } catch (\Aurelia\Runtime\RuntimeException $e) {
            // the failing part is ${b} — the message names that expression
            $this->assertStringContainsString('in "b"', $e->getMessage());
        }
    }

    #[Test]
    public function eval_error_names_the_expression_source(): void
    {
        try {
            Fixture::create('<p>${s.length}</p>', ['s' => 'abc']);
            $this->fail('expected RuntimeException');
        } catch (\Aurelia\Runtime\RuntimeException $e) {
            $this->assertStringContainsString('.length', $e->getMessage());
            $this->assertStringContainsString('in "s.length"', $e->getMessage());
        }
    }

    #[Test]
    public function scalar_method_error_names_the_expression_source(): void
    {
        try {
            Fixture::create('<p title.bind="s.toUpperCase()">x</p>', ['s' => 'abc']);
            $this->fail('expected RuntimeException');
        } catch (\Aurelia\Runtime\RuntimeException $e) {
            $this->assertStringContainsString('in "s.toUpperCase()"', $e->getMessage());
        }
    }

    #[Test]
    public function repeat_iterable_error_names_the_expression_source(): void
    {
        try {
            Fixture::create('<p repeat.for="i of s.length">${i}</p>', ['s' => 'abc']);
            $this->fail('expected RuntimeException');
        } catch (\Aurelia\Runtime\RuntimeException $e) {
            $this->assertStringContainsString('in "i of s.length"', $e->getMessage());
        }
    }

}

use Aurelia\RuntimeHtml\ValueConverter;

#[ValueConverter(name: 'wrap')]
class Wrap
{
    public function toView(mixed $value, string $wrap = ''): string
    {
        return $wrap . strtoupper((string) $value) . $wrap;
    }
}

#[CustomAttribute(name: 'write-back', bindables: ['val' => ['mode' => 'fromView']])]
class WriteBack
{
    public mixed $val = null;

    public function bound(Controller $initiator, ?Controller $parent): void
    {
        $this->val = 'wrote';
    }
}
