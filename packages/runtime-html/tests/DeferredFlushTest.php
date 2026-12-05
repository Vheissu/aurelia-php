<?php

declare(strict_types=1);

namespace Aurelia\RuntimeHtml\Tests;

use Aurelia\RuntimeHtml\Bindable;
use Aurelia\RuntimeHtml\CustomElement;
use Aurelia\Testing\Fixture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Deferred DOM flush: leaf DOM-writing bindings evaluate once after the
 * whole tree has reached `attached`, so state mutated in lifecycle hooks
 * is visible in the output.
 */

#[CustomElement(name: 'hook-el', template: '<i>${x} ${y}</i>', bindables: ['x'])]
final class HookEl
{
    public string $x = '?';
    public string $y = '?';

    public function bound(): void
    {
        $this->y = 'bound!';
    }

    public function attached(): void
    {
        $this->x = 'attached-x';
    }
}

#[CustomElement(name: 'writer-el2', template: '<u>${v}</u>', bindables: ['v' => ['mode' => 'fromView']])]
final class WriterEl2
{
    public string $v = 'child-val';
}

final class DeferredFlushTest extends TestCase
{
    #[Test]
    public function bound_hook_mutation_is_visible(): void
    {
        $f = Fixture::create('<hook-el x="1"></hook-el>', [], [HookEl::class]);
        $f->assertHtml('<hook-el><i>attached-x bound!</i></hook-el>');
    }

    #[Test]
    public function from_view_writeback_reaches_earlier_interpolation(): void
    {
        // the ${wrote} precedes the element but is evaluated at flush —
        // after the child's `bound` write-back
        $f = Fixture::create(
            '<p>${wrote}</p><writer-el2 v.from-view="wrote"></writer-el2>',
            [],
            [WriterEl2::class],
        );
        $f->assertHtml('<p>child-val</p><writer-el2><u>child-val</u></writer-el2>');
    }

    #[Test]
    public function from_view_writeback_reaches_later_interpolation(): void
    {
        $f = Fixture::create(
            '<writer-el2 v.from-view="wrote"></writer-el2><p>${wrote}</p>',
            [],
            [WriterEl2::class],
        );
        $f->assertHtml('<writer-el2><u>child-val</u></writer-el2><p>child-val</p>');
    }
}
