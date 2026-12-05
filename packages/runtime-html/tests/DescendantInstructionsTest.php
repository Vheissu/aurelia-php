<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\RuntimeHtml\Controller;
use Aurelia\RuntimeHtml\CustomAttribute;
use Aurelia\RuntimeHtml\HydrationContext;
use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Descendant-instructions API: a custom attribute can reach, at binding
 * time, the compiled instructions of descendant targets inside its host
 * element (required for phase-4 tooling).
 */
final class DescendantInstructionsTest extends TestCase
{
    #[Test]
    public function controller_lists_descendant_bound_properties(): void
    {
        $f = Fixture::create(
            '<div probe><span title.bind="t"></span><b class.bind="c">x</b></div>',
            ['t' => 'x', 'c' => 'y'],
            [ProbeAttr::class],
        );
        $f->assertHtml('<div><span title="x"></span><b class="y">x</b></div>');
        $this->assertSame(['title', 'class'], ProbeAttr::$names);
    }

    #[Test]
    public function rows_return_node_and_instruction_list(): void
    {
        ProbeRowsAttr::$rows = [];
        Fixture::create(
            '<div probe-rows><span title.bind="t">x</span><p>plain</p></div>',
            ['t' => 'v'],
            [ProbeRowsAttr::class],
        );
        $rows = ProbeRowsAttr::$rows;
        $this->assertCount(1, $rows);
        [$node, $instructions] = $rows[0];
        $this->assertInstanceOf(\Dom\Node::class, $node);
        $this->assertNotEmpty($instructions);
    }

    #[Test]
    public function hydration_context_is_injectable(): void
    {
        HcAttr::$found = null;
        Fixture::create(
            '<div hc><span title.bind="t">x</span></div>',
            ['t' => 'v'],
            [HcAttr::class],
        );
        $this->assertNotNull(HcAttr::$found);
        $this->assertInstanceOf(
            \Aurelia\TemplateCompiler\Instruction\HydrateAttributeInstruction::class,
            HcAttr::$found->instruction,
        );
    }
}

#[CustomAttribute(name: 'probe')]
class ProbeAttr
{
    /** @var list<string> */
    public static array $names = [];

    public function __construct(private readonly Controller $controller)
    {
    }

    public function bound(Controller $initiator, ?Controller $parent): void
    {
        self::$names = $this->controller->descendantBoundPropertyNames();
    }
}

#[CustomAttribute(name: 'probe-rows')]
class ProbeRowsAttr
{
    /** @var list<array{\Dom\Node|\Aurelia\RuntimeHtml\Dom\RenderLocation, list<\Aurelia\TemplateCompiler\Instruction\Instruction>}> */
    public static array $rows = [];

    public function __construct(private readonly Controller $controller)
    {
    }

    public function bound(Controller $initiator, ?Controller $parent): void
    {
        self::$rows = $this->controller->descendantInstructionRows();
    }
}

#[CustomAttribute(name: 'hc')]
class HcAttr
{
    public static ?object $found = null;

    public function __construct(private readonly HydrationContext $hc)
    {
    }

    public function bound(Controller $initiator, ?Controller $parent): void
    {
        self::$found = $this->hc;
    }
}
