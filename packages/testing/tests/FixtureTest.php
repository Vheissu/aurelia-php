<?php

declare(strict_types=1);

namespace Aurelia\Testing\Tests;

use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FixtureTest extends TestCase
{
    #[Test]
    public function creates_anonymous_vm_from_array(): void
    {
        $f = Fixture::create('<p>${msg}</p>', ['msg' => 'hi']);
        $f->assertHtml('<p>hi</p>');
    }

    #[Test]
    public function uses_object_vm_directly(): void
    {
        $vm = new class {
            public string $who = 'd';
        };
        $f = Fixture::create('<p>${who}</p>', $vm);
        $f->assertHtml('<p>d</p>');
    }

    #[Test]
    public function null_component_renders_static_template(): void
    {
        $f = Fixture::create('<b>x</b>');
        $f->assertHtml('<b>x</b>');
    }

    #[Test]
    public function query_returns_elements(): void
    {
        $f = Fixture::create('<div><span id="a">1</span><span id="b">2</span></div>');
        $this->assertSame('1', $f->query('#a')?->textContent);
        $this->assertCount(2, $f->queryAll('span'));
        $this->assertNull($f->query('#missing'));
    }

    #[Test]
    public function text_returns_host_text_content(): void
    {
        $f = Fixture::create('<div>a<span>b</span>c</div>');
        $this->assertSame('abc', $f->text());
    }

    #[Test]
    public function normalize_collapses_whitespace_between_tags(): void
    {
        $this->assertSame('<a><b>x</b></a>', Fixture::normalizeHtml("<a>\n  <b>x</b>\n</a>"));
    }

    #[Test]
    public function normalize_strips_empty_boolean_attribute_values(): void
    {
        $this->assertSame('<input checked>', Fixture::normalizeHtml('<input checked="">'));
    }

    #[Test]
    public function normalize_drops_trailing_style_semicolon(): void
    {
        $this->assertSame('<div style="color: red">', Fixture::normalizeHtml('<div style="color: red;">'));
    }

    #[Test]
    public function controller_exposes_root_controller(): void
    {
        $f = Fixture::create('<p>x</p>');
        $this->assertNotNull($f->controller());
    }
}
